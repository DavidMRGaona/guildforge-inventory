<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Actions;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Application\Spreadsheets\DTOs\SpreadsheetTemplateDTO;
use App\Application\Spreadsheets\Services\SpreadsheetWriterInterface;
use App\Domain\Spreadsheets\Exceptions\SpreadsheetReadException;
use App\Domain\Spreadsheets\Exceptions\SpreadsheetWriteException;
use App\Filament\Concerns\ChecksPermissions;
use App\Filament\Impersonation\ReadOnlyActions;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\DTOs\Import\ItemImportPreviewDTO;
use Modules\Inventory\Application\DTOs\Import\ItemImportProblemDTO;
use Modules\Inventory\Application\Services\ItemImportServiceInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Enums\ImportColumn;
use Modules\Inventory\Domain\Enums\ImportProblem;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\Exceptions\ItemImportFailedException;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Filament\Support\ItemTexts;
use Modules\Inventory\Infrastructure\Services\Import\ItemImportNames;
use Modules\Inventory\Infrastructure\Services\Import\ItemImportSpreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Importar» on the inventory list: download the template, upload a `.xlsx` or `.csv`, see every
 * problem by row and column and what would be created, then import it all or nothing. Only with
 * `inventory.manage`, checked again on every step on the server. The file is read again when
 * importing, so nothing the preview showed is trusted, and the upload is deleted whatever the
 * outcome.
 *
 * Not marked as reading: a read-only impersonation refuses it. The template only reads, so that
 * one is.
 */
final class ImportItemsAction
{
    use ChecksPermissions;

    public const string NAME = 'importItems';

    public const string TEMPLATE_NAME = 'downloadItemImportTemplate';

    /** Problems listed in the preview; the rest are counted */
    public const int LISTED_PROBLEMS = 100;

    public static function make(): Action
    {
        /** @var view-string $previewView */
        $previewView = 'inventory::filament.item-import-preview';

        return Action::make(self::NAME)
            ->label(self::text('action.label'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->authorize(static fn (): bool => self::allowed())
            ->modalHeading(self::text('action.heading'))
            ->modalDescription(self::text('action.description'))
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel(self::text('action.submit'))
            // Only a file the import would take now; the server checks it all again anyway
            ->modalSubmitAction(static fn (Action $action, Action $import): Action => $action->disabled(! self::canImport(self::mountedData($import))))
            ->steps([
                Step::make('file')
                    ->label(self::text('steps.file'))
                    ->schema([
                        FileUpload::make('file')
                            ->label(self::text('fields.file'))
                            ->helperText(self::text('fields.file_help', ['max' => ItemImportServiceInterface::MAX_ROWS, 'size' => self::maxSize()]))
                            ->required()
                            ->storeFiles(false)
                            ->maxSize(intdiv(ItemImportServiceInterface::MAX_BYTES, 1024))
                            ->validationMessages(['max' => self::text('fields.file_too_large', ['size' => self::maxSize()])])
                            ->rule(static fn (): Closure => self::readableRule()),
                        Actions::make([self::templateAction()])->key('template'),
                    ]),
                Step::make('preview')
                    ->label(self::text('steps.preview'))
                    ->schema([
                        View::make($previewView)
                            ->viewData(static fn (Get $get): array => self::previewData($get('file'))),
                    ]),
            ])
            ->action(static function (array $data): void {
                self::import($data);
            });
    }

    /** The `.xlsx` with every column and an example row, built with the core's writer */
    public static function templateAction(): Action
    {
        return ReadOnlyActions::allow(Action::make(self::TEMPLATE_NAME)
            ->label(self::text('template.label'))
            ->icon('heroicon-o-arrow-down-tray')
            ->link()
            ->authorize(static fn (): bool => self::allowed())
            ->action(static fn (): ?StreamedResponse => self::downloadTemplate()));
    }

    /**
     * The template as a download; nothing without the permission, and a notification instead of
     * an error when the writer fails
     */
    public static function downloadTemplate(): ?StreamedResponse
    {
        if (! self::allowed()) {
            self::notify('danger', 'not_allowed');

            return null;
        }

        try {
            $bytes = self::templateBytes();
        } catch (SpreadsheetWriteException) {
            self::notify('danger', 'template_failed');

            return null;
        }

        return response()->streamDownload(
            static function () use ($bytes): void {
                echo $bytes;
            },
            self::text('template.file_name'),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * @throws SpreadsheetWriteException
     */
    public static function templateBytes(): string
    {
        $year = (int) app(TimezoneServiceInterface::class)->today()->format('Y');
        $example = [
            ImportColumn::Name->value => self::text('template.example_name'),
            ImportColumn::Description->value => self::text('template.example_description'),
            ImportColumn::Category->value => self::text('template.example_category'),
            ImportColumn::Location->value => self::text('template.example_location'),
            ImportColumn::Quantity->value => 10,
            ImportColumn::Condition->value => ItemTexts::condition(ItemCondition::Good->value),
            ImportColumn::AcquisitionType->value => ItemTexts::acquisitionType(AcquisitionType::Purchase->value),
            ImportColumn::AcquiredOn->value => sprintf('15/03/%04d', $year - 1),
            ImportColumn::UnitValue->value => self::text('template.example_unit_value'),
            ImportColumn::VoucherReference->value => self::text('template.example_voucher'),
            ImportColumn::BookValue->value => null,
            ImportColumn::Encumbrances->value => null,
            ImportColumn::Notes->value => null,
            ImportColumn::Barcode->value => null,
        ];

        return app(SpreadsheetWriterInterface::class)->write(new SpreadsheetTemplateDTO(
            headers: array_map(static fn (ImportColumn $column): string => ItemImportNames::column($column), ImportColumn::cases()),
            rows: [array_map(static fn (ImportColumn $column): string|int|null => $example[$column->value], ImportColumn::cases())],
            sheetName: self::text('template.sheet_name'),
        ));
    }

    /**
     * Reads the file again and imports it; the upload is forgotten whatever happens
     *
     * @param  array<string, mixed>  $data
     */
    public static function import(array $data): void
    {
        $file = self::uploadedFile($data['file'] ?? null);

        try {
            // Checked again here: the permission may be gone since the dialog opened
            if (! self::allowed()) {
                self::notify('danger', 'not_allowed');

                return;
            }

            // The field is required: only a forged call gets here without a file
            if (! $file instanceof TemporaryUploadedFile) {
                return;
            }

            try {
                $sheet = app(ItemImportSpreadsheet::class)->read($file->getRealPath());
            } catch (SpreadsheetReadException $exception) {
                Notification::make()->danger()->title(self::text('notifications.unreadable_title'))->body($exception->userMessage())->send();

                return;
            }

            $actor = auth()->id();

            try {
                $result = app(ItemImportServiceInterface::class)->import($sheet, is_string($actor) ? $actor : null);
            } catch (ItemImportFailedException $exception) {
                // Only the class of what stopped it: never a row
                Log::warning('Inventory: an import could not be written', ['actor_id' => $actor, 'cause' => $exception->cause]);
                self::notify('danger', 'failed');

                return;
            }

            if (! $result->imported) {
                Notification::make()
                    ->warning()
                    ->title(self::text('notifications.not_imported_title'))
                    ->body(self::notImportedReason($result->preview))
                    ->persistent()
                    ->send();

                return;
            }

            $totals = $result->preview->totals;
            Log::info('Inventory: items imported from the panel', [
                'actor_id' => $actor,
                ...self::impersonation(),
                'items' => $totals->items,
                'units' => $totals->units,
            ]);

            Notification::make()
                ->success()
                ->title(trans_choice('inventory::messages.import.notifications.imported_title', $totals->items, ['count' => $totals->items]))
                ->body(ItemTexts::totals($totals))
                ->send();
        } finally {
            if ($file instanceof TemporaryUploadedFile) {
                self::forget($file);
            }
        }
    }

    /**
     * The dialog was closed or cancelled with a file in it: the page calls this from
     * unmountAction(), which Filament runs when the dialog goes away, and the upload is deleted
     * so nothing is left behind. After an import the file is already gone.
     */
    public static function forgetWhenClosing(Component $page): void
    {
        self::forgetAfterFailedConfirmation($page);
    }

    /**
     * Confirming checked the dialog and refused it (a file the reader refuses, too large…): the
     * upload is deleted and the field emptied, so no file is left behind waiting for another try.
     * Moving between steps keeps it. Filament has no hook for a refused confirmation, so the page
     * calls this from callMountedAction().
     */
    public static function forgetAfterFailedConfirmation(Component $page): void
    {
        if (! property_exists($page, 'mountedActions') || ! is_array($page->mountedActions)) {
            return;
        }

        $index = array_key_last($page->mountedActions);
        $entry = $index === null ? null : $page->mountedActions[$index];

        if (! is_array($entry) || ($entry['name'] ?? null) !== self::NAME || ! is_array($entry['data'] ?? null)) {
            return;
        }

        foreach (is_array($entry['data']['file'] ?? null) ? $entry['data']['file'] : [$entry['data']['file'] ?? null] as $state) {
            $file = self::uploadedFile($state);

            if ($file instanceof TemporaryUploadedFile) {
                self::forget($file);
            }
        }

        $page->mountedActions[$index]['data']['file'] = [];
    }

    /**
     * What the preview draws: the problems as sentences, a hundred at most, and the totals
     *
     * @return array{preview: ItemImportPreviewDTO|null, error: string|null, problems: list<string>, moreProblems: int, totals: string, missingColumns: string, importDate: string|null}
     */
    public static function previewData(mixed $state): array
    {
        $empty = ['preview' => null, 'error' => null, 'problems' => [], 'moreProblems' => 0, 'totals' => '', 'missingColumns' => '', 'importDate' => null];
        $file = self::uploadedFile($state);

        // Filament draws a mounted action's modal without asking whether the action may be seen,
        // and the page's mounted actions can be written by hand: the preview needs the permission
        if (! self::allowed() || ! $file instanceof TemporaryUploadedFile) {
            return $empty;
        }

        try {
            $preview = app(ItemImportSpreadsheet::class)->preview($file->getRealPath());
        } catch (SpreadsheetReadException $exception) {
            return [...$empty, 'error' => $exception->userMessage()];
        }

        return [
            'preview' => $preview,
            'error' => null,
            'problems' => array_map(self::problem(...), array_slice($preview->problems, 0, self::LISTED_PROBLEMS)),
            'moreProblems' => max(0, count($preview->problems) - self::LISTED_PROBLEMS),
            'totals' => ItemTexts::totals($preview->totals),
            'missingColumns' => implode(', ', array_map(static fn (ImportColumn $column): string => ItemImportNames::column($column), $preview->missingColumns)),
            'importDate' => $preview->importDateRefusal instanceof DateRefusal
                ? ItemTexts::dateRefusal('movements.validation.occurred_on', $preview->importDateRefusal)
                : null,
        ];
    }

    /**
     * Why nothing was imported, in the order the preview shows it
     */
    private static function notImportedReason(ItemImportPreviewDTO $preview): string
    {
        return match (true) {
            $preview->missingColumns !== [] || $preview->repeatedColumns !== [] => self::text('notifications.not_imported_columns_body'),
            $preview->importDateRefusal instanceof DateRefusal => self::text('notifications.not_imported_date_body', [
                'reason' => ItemTexts::dateRefusal('movements.validation.occurred_on', $preview->importDateRefusal),
            ]),
            $preview->problems !== [] => self::text('notifications.not_imported_body'),
            $preview->totalTooHigh => self::text('notifications.not_imported_total_body'),
            default => self::text('notifications.not_imported_empty_body'),
        };
    }

    /**
     * «Fila 5, columna «Cantidad»: no es un número entero»
     */
    private static function problem(ItemImportProblemDTO $problem): string
    {
        $max = match ($problem->problem) {
            ImportProblem::UnitsOutOfRange => number_format(InventoryItem::MAX_UNITS, 0, '', self::itemText('money_thousands')),
            ImportProblem::AmountTooHigh => self::maxAmount(),
            default => (string) $problem->max,
        };

        return self::text('preview.problem', [
            'row' => $problem->row,
            'column' => ItemImportNames::column($problem->column),
            'problem' => self::text('problems.'.$problem->problem->value, ['max' => $max]),
        ]);
    }

    /**
     * The reader's own message on the file field when the file is not a spreadsheet it reads
     */
    private static function readableRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $file = self::uploadedFile($value);

            // Nothing reaches the reader without the permission, whatever the page was sent
            if (! self::allowed() || ! $file instanceof TemporaryUploadedFile) {
                return;
            }

            try {
                app(ItemImportSpreadsheet::class)->read($file->getRealPath());
            } catch (SpreadsheetReadException $exception) {
                $fail($exception->userMessage());
            }
        };
    }

    /**
     * What the dialog holds now, as the page keeps it: the action's own data is not filled in yet
     * when its buttons are drawn
     *
     * @return array<string, mixed>
     */
    private static function mountedData(Action $import): array
    {
        $livewire = $import->getLivewire();
        $mounted = is_object($livewire) && property_exists($livewire, 'mountedActions') ? $livewire->mountedActions : [];

        foreach (array_reverse(is_array($mounted) ? $mounted : []) as $entry) {
            if (is_array($entry) && ($entry['name'] ?? null) === self::NAME && is_array($entry['data'] ?? null)) {
                return $entry['data'];
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function canImport(array $data): bool
    {
        $preview = self::previewData($data['file'] ?? null)['preview'];

        return $preview instanceof ItemImportPreviewDTO && $preview->canImport();
    }

    /** The upload and the file Livewire keeps beside it with its original name */
    private static function forget(TemporaryUploadedFile $file): void
    {
        $file->delete();
        FileUploadConfiguration::storage()->delete(FileUploadConfiguration::path($file->getFilename().'.json'));
    }

    /**
     * Who really ran it while impersonating: a simulated import is undone, so the log must not
     * read as if the impersonated account had imported anything
     *
     * @return array{impersonator_id?: mixed, simulated?: true}
     */
    private static function impersonation(): array
    {
        $context = app(ImpersonationContextInterface::class);

        if (! $context->isActive()) {
            return [];
        }

        return ['impersonator_id' => $context->impersonator()?->getAuthIdentifier(), 'simulated' => true];
    }

    /** «2 MB»: the size a file may have */
    private static function maxSize(): string
    {
        return self::text('fields.megabytes', ['count' => intdiv(ItemImportServiceInterface::MAX_BYTES, 1024 * 1024)]);
    }

    /** «9.999.999.999,99 €»: the most an amount holds */
    public static function maxAmount(): string
    {
        return ItemTexts::money(Money::fromCents(Money::MAX_CENTS));
    }

    private static function allowed(): bool
    {
        return self::userCan(InventoryPermissions::MANAGE);
    }

    private static function notify(string $status, string $key): void
    {
        Notification::make()
            ->status($status)
            ->title(self::text('notifications.'.$key.'_title'))
            ->body(self::text('notifications.'.$key.'_body'))
            ->send();
    }

    /** The file of the upload field: Filament keeps a list of one, Livewire's rule the file */
    private static function uploadedFile(mixed $state): ?TemporaryUploadedFile
    {
        if (is_array($state)) {
            $state = array_first($state);
        }

        return $state instanceof TemporaryUploadedFile ? $state : null;
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('inventory::messages.import.'.$key, $replace);
    }

    private static function itemText(string $key): string
    {
        return (string) __('inventory::messages.items.'.$key);
    }
}

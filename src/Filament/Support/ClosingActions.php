<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use App\Application\Services\TimezoneServiceInterface;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Component;
use Modules\Inventory\Application\DTOs\ApprovalDTO;
use Modules\Inventory\Application\DTOs\ClosingPreviewDTO;
use Modules\Inventory\Application\Services\ClosingServiceInterface;
use Modules\Inventory\Domain\Entities\Closing;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Exceptions\ClosingNotFoundException;
use Modules\Inventory\Domain\Exceptions\ClosingRefusedException;
use Modules\Inventory\Domain\Repositories\ClosingRepositoryInterface;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

/**
 * What can be done to the closings, all with `inventory.close` (InventoryClosingPolicy):
 * «Cerrar inventario» in the list's header, in two steps (label and day, then what the copy will
 * hold); «Reabrir» and «Aprobar» on a closing still waiting for approval, in the list's ⋯ menu
 * and in its page's header, each with a dialog and a box to tick. The fields refuse what the
 * service would; the service checks it all again, and a refusal that slips past the fields is
 * shown on a notice, never as an error page.
 */
final class ClosingActions
{
    public const string CLOSE = 'closeInventory';

    public const string REOPEN = 'reopen';

    public const string APPROVE = 'approve';

    public static function close(): Action
    {
        /** @var view-string $preview */
        $preview = 'inventory::filament.closing-preview';

        return Action::make(self::CLOSE)
            ->label(self::text('close.label'))
            ->icon('heroicon-o-lock-closed')
            ->authorize(static fn (): bool => Gate::allows('close', InventoryClosingModel::class))
            // One closing waits for approval at a time; the service refuses another all the same
            ->disabled(static fn (): bool => app(ClosingRepositoryInterface::class)->anyUnapproved())
            ->tooltip(static fn (): ?string => app(ClosingRepositoryInterface::class)->anyUnapproved() ? self::text('close.busy') : null)
            ->modalHeading(self::text('close.heading'))
            ->modalDescription(self::text('close.description'))
            ->modalSubmitActionLabel(self::text('close.submit'))
            ->steps([
                Step::make('data')
                    ->label(self::text('close.steps.data'))
                    ->schema([
                        TextInput::make('label')
                            ->label(self::text('fields.label'))
                            ->helperText(self::text('helpers.label').' '.__('inventory::messages.no_people_label'))
                            ->required()
                            ->maxLength(Closing::LABEL_MAX_LENGTH)
                            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                if (is_string($value) && app(ClosingServiceInterface::class)->isLabelTaken($value)) {
                                    $fail(ClosingTexts::refusal(ClosingRefusal::LabelTaken));
                                }
                            }),

                        DatePicker::make('closed_on')
                            ->label(self::text('fields.closed_on'))
                            ->helperText(self::text('helpers.closed_on'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->default(static fn (): string => self::defaultClosingDay())
                            ->maxDate(static fn (): string => self::today()->format('Y-m-d'))
                            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                $day = self::day($value);

                                if ($day === null) {
                                    return;
                                }

                                $refusal = app(ClosingServiceInterface::class)->dateRefusal($day);

                                if ($refusal !== null) {
                                    $fail(ClosingTexts::refusal($refusal, app(ClosingRepositoryInterface::class)->lastApprovedClosedOn()));
                                }
                            }),
                    ]),

                Step::make('preview')
                    ->label(self::text('close.steps.preview'))
                    ->schema([
                        View::make($preview)
                            ->viewData(static fn (Get $get): array => self::previewData($get('closed_on'))),
                    ]),
            ])
            ->action(static function (Action $action, Component $livewire, array $data): void {
                $actor = auth()->id();

                try {
                    $closing = app(ClosingServiceInterface::class)->close(
                        self::string($data['label'] ?? null),
                        self::day($data['closed_on'] ?? null) ?? '',
                        is_string($actor) ? $actor : null,
                    );
                } catch (ClosingRefusedException $refused) {
                    self::refuse($action, ClosingTexts::refusal($refused->reason, app(ClosingRepositoryInterface::class)->lastApprovedClosedOn()));
                } catch (InvalidArgumentException) {
                    self::refuse($action, self::text('refusals.not_saved'));
                }

                Notification::make()->success()->title(self::text('close.done'))->send();

                $livewire->redirect(InventoryClosingResource::getUrl('view', ['record' => $closing->id]));
            });
    }

    /**
     * @param  bool  $leavesPage  on the closing's own page, which is gone once it is reopened
     */
    public static function reopen(bool $leavesPage = false): Action
    {
        return Action::make(self::REOPEN)
            ->label(self::text('reopen.label'))
            ->icon('heroicon-o-lock-open')
            ->color('danger')
            // Only one waiting for approval (the policy); the service checks it again under a lock
            ->authorize('reopen')
            ->modalHeading(static fn (InventoryClosingModel $record): string => self::text('reopen.heading', ['label' => $record->label]))
            ->modalDescription(self::text('reopen.description'))
            ->modalSubmitActionLabel(self::text('reopen.submit'))
            ->schema([
                Checkbox::make('confirmation')
                    ->label(self::text('reopen.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->action(static function (Action $action, Component $livewire, InventoryClosingModel $record) use ($leavesPage): void {
                try {
                    app(ClosingServiceInterface::class)->reopen($record->id);
                } catch (ClosingRefusedException $refused) {
                    self::refuse($action, ClosingTexts::refusal($refused->reason));
                } catch (ClosingNotFoundException) {
                    // Reopened meanwhile: what was asked is done
                }

                Notification::make()->success()->title(self::text('reopen.done'))->send();

                if ($leavesPage) {
                    $livewire->redirect(InventoryClosingResource::getUrl('index'));
                }
            });
    }

    public static function approve(): Action
    {
        return Action::make(self::APPROVE)
            ->label(self::text('approve.label'))
            ->icon('heroicon-o-check-badge')
            ->color('success')
            // Only once (the policy); the service checks it again under a lock
            ->authorize('approve')
            ->modalHeading(static fn (InventoryClosingModel $record): string => self::text('approve.heading', ['label' => $record->label]))
            ->modalDescription(self::text('approve.description'))
            ->modalSubmitActionLabel(self::text('approve.submit'))
            ->schema(static fn (InventoryClosingModel $record): array => [
                DatePicker::make('approved_on')
                    ->label(self::text('fields.approved_on'))
                    ->helperText(self::text('helpers.approved_on'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->required()
                    ->minDate($record->closed_on->format('Y-m-d'))
                    ->maxDate(static fn (): string => self::today()->format('Y-m-d'))
                    ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $day = self::day($value);

                        if ($day === null) {
                            return;
                        }

                        try {
                            $refusal = app(ClosingServiceInterface::class)->approvalRefusal($record->id, $day);
                        } catch (ClosingNotFoundException) {
                            $refusal = null;
                        }

                        if ($refusal !== null) {
                            $fail(ClosingTexts::refusal($refusal, $record->closed_on));
                        }
                    }),

                TextInput::make('approval_reference')
                    ->label(self::text('fields.approval_reference'))
                    ->helperText(self::text('helpers.approval_reference').' '.__('inventory::messages.no_people_reference'))
                    ->required()
                    ->maxLength(Closing::REFERENCE_MAX_LENGTH),

                Checkbox::make('confirmation')
                    ->label(self::text('approve.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->action(static function (Action $action, InventoryClosingModel $record, array $data): void {
                $actor = auth()->id();

                try {
                    app(ClosingServiceInterface::class)->approve(
                        $record->id,
                        new ApprovalDTO(self::day($data['approved_on'] ?? null) ?? '', self::string($data['approval_reference'] ?? null)),
                        is_string($actor) ? $actor : null,
                    );
                } catch (ClosingRefusedException $refused) {
                    self::refuse($action, ClosingTexts::refusal($refused->reason, $record->closed_on));
                } catch (ClosingNotFoundException) {
                    self::refuse($action, self::text('refusals.not_found'));
                } catch (InvalidArgumentException) {
                    self::refuse($action, self::text('refusals.not_saved'));
                }

                $record->refresh();

                Notification::make()->success()->title(self::text('approve.done'))->send();
            });
    }

    /**
     * The day the dialog offers: the end of last year from January to June, when the year just
     * ended is usually what the assembly approves, and today from July
     */
    public static function defaultClosingDay(): string
    {
        $today = self::today();

        return (int) $today->format('n') <= 6
            ? ((int) $today->format('Y') - 1).'-12-31'
            : $today->format('Y-m-d');
    }

    /**
     * What the preview step draws: nothing for whoever may not close, nor for a day not chosen
     * yet (Filament draws a mounted action's dialog without asking whether it may be seen)
     *
     * @return array{preview: ClosingPreviewDTO|null, date: string}
     */
    private static function previewData(mixed $closedOn): array
    {
        $day = self::day($closedOn);

        if ($day === null || ! Gate::allows('close', InventoryClosingModel::class)) {
            return ['preview' => null, 'date' => ''];
        }

        try {
            $preview = app(ClosingServiceInterface::class)->preview($day);
        } catch (InvalidArgumentException) {
            return ['preview' => null, 'date' => ''];
        }

        return ['preview' => $preview, 'date' => (new DateTimeImmutable($day))->format('d/m/Y')];
    }

    private static function refuse(Action $action, string $message): never
    {
        Notification::make()->danger()->title($message)->send();

        $action->halt();

        // halt() always throws; this only tells static analysis so
        throw new \LogicException('The action was not halted');
    }

    private static function today(): DateTimeImmutable
    {
        return app(TimezoneServiceInterface::class)->today();
    }

    /**
     * A day as the date fields hold it, Y-m-d; null when there is none
     */
    private static function day(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (! is_string($value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));

        return $date instanceof DateTimeImmutable ? $date->format('Y-m-d') : null;
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return ClosingTexts::text($key, $replace);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Application\Spreadsheets\DTOs\SpreadsheetDTO;
use App\Application\Spreadsheets\DTOs\SpreadsheetTemplateDTO;
use App\Application\Spreadsheets\Services\SpreadsheetWriterInterface;
use App\Domain\Spreadsheets\Exceptions\SpreadsheetWriteException;
use App\Filament\Impersonation\ReadOnlyActions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\DTOs\Import\ItemImportPreviewDTO;
use Modules\Inventory\Application\DTOs\Import\ItemImportProblemDTO;
use Modules\Inventory\Application\DTOs\Import\ItemImportResultDTO;
use Modules\Inventory\Application\DTOs\InventoryTotalsDTO;
use Modules\Inventory\Application\Services\ItemImportServiceInterface;
use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Enums\ImportColumn;
use Modules\Inventory\Domain\Enums\ImportProblem;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Filament\Actions\ImportItemsAction;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\WritesImportFiles;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Importar» on the inventory list: only with `inventory.manage`, checked again when it runs;
 * the uploaded file is previewed, imported all or nothing and deleted whatever the outcome.
 */
final class ImportItemsActionTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryClosings;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;
    use WritesImportFiles;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private UserModel $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class]);
        $this->travelTo('2026-06-15 10:00:00');
        $this->manager = $this->userWith(InventoryPermissions::MANAGE);
        $this->actingAs($this->manager);
    }

    public function test_the_action_sits_after_creating_an_item(): void
    {
        $page = Livewire::test(ListInventoryItems::class)->instance();
        $this->assertInstanceOf(ListInventoryItems::class, $page);
        $names = array_map(
            static fn (Action|ActionGroup $action): string => $action instanceof Action ? (string) $action->getName() : 'group',
            $page->getCachedHeaderActions(),
        );

        $this->assertSame(['create', ImportItemsAction::NAME], array_slice($names, 0, 2));
    }

    public function test_the_action_shows_only_to_whoever_manages_the_inventory(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));
        Livewire::test(ListInventoryItems::class)->assertActionHidden(ImportItemsAction::NAME);

        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY, InventoryPermissions::MANAGE));
        Livewire::test(ListInventoryItems::class)->assertActionVisible(ImportItemsAction::NAME);
    }

    public function test_a_forged_import_without_managing_creates_nothing(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        // Filament refuses to mount a hidden action, so the mounted state is written by hand
        Livewire::test(ListInventoryItems::class)
            ->set('mountedActions', [['name' => ImportItemsAction::NAME, 'arguments' => [], 'context' => [], 'data' => []]])
            ->set('mountedActions.0.data.file', $this->upload([$this->importRow()]))
            ->call('callMountedAction');

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_calling_the_import_without_managing_creates_nothing_and_forgets_the_file(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        ImportItemsAction::import(['file' => [$this->temporaryUpload([$this->importRow()])]]);

        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame([], $this->temporaryUploads());
    }

    public function test_a_forged_dialog_without_managing_previews_nothing(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        $page = Livewire::test(ListInventoryItems::class)
            ->set('mountedActions', [['name' => ImportItemsAction::NAME, 'arguments' => [], 'context' => [], 'data' => []]])
            ->set('mountedActions.0.data.file', $this->upload([$this->importRow(['Categoría' => 'Categoría nueva'])]));

        $this->assertStringNotContainsString('Categoría nueva', $this->dialogHtml($page));
    }

    public function test_a_permission_lost_after_opening_the_dialog_creates_nothing(): void
    {
        $page = Livewire::test(ListInventoryItems::class)
            ->mountAction(ImportItemsAction::NAME)
            ->setActionData(['file' => $this->upload([$this->importRow()])]);

        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));
        $page->callMountedAction();

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_importing_creates_the_items_as_the_signed_in_account_and_says_how_many(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->callAction(ImportItemsAction::NAME, data: ['file' => $this->upload([
                $this->importRow(),
                $this->importRow(['Nombre' => 'Mesa', 'Cantidad' => '2']),
            ])])
            ->assertHasNoActionErrors()
            ->assertNotified(trans_choice('inventory::messages.import.notifications.imported_title', 2, ['count' => 2]));

        $this->assertSame(2, InventoryItemModel::query()->where('created_by', $this->manager->id)->count());
        $this->assertSame(2, InventoryMovementModel::query()->where('actor_id', $this->manager->id)->where('type', 'imported')->count());
        $this->assertSame([], $this->temporaryUploads());
    }

    public function test_a_file_with_a_wrong_row_imports_nothing_and_is_forgotten(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->callAction(ImportItemsAction::NAME, data: ['file' => $this->upload([
                $this->importRow(['Categoría' => 'Juegos de mesa']),
                $this->importRow(['Cantidad' => '0']),
            ])])
            ->assertNotified(__('inventory::messages.import.notifications.not_imported_title'));

        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame(0, InventoryCategoryModel::query()->count());
        $this->assertSame([], $this->temporaryUploads());
    }

    public function test_a_failing_write_is_a_notification_saves_nothing_and_forgets_the_file(): void
    {
        $this->app->instance(MovementRepositoryInterface::class, new class implements MovementRepositoryInterface
        {
            public function record(Movement $movement): void
            {
                throw new QueryException('testing', 'insert into inventory_movements', [], new PDOException('connection lost'));
            }
        });

        Livewire::test(ListInventoryItems::class)
            ->callAction(ImportItemsAction::NAME, data: ['file' => $this->upload([$this->importRow(['Categoría' => 'Juegos de mesa'])])])
            ->assertNotified(__('inventory::messages.import.notifications.failed_title'));

        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame(0, InventoryCategoryModel::query()->count());
        $this->assertSame([], $this->temporaryUploads());
    }

    public function test_a_file_the_reader_refuses_is_a_field_error_and_is_forgotten(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->callAction(ImportItemsAction::NAME, data: [
                'file' => UploadedFile::fake()->createWithContent('inventario.csv', "%PDF-1.4\n\x00\x01 binary"),
            ])
            ->assertHasActionErrors(['file'])
            ->assertSet('mountedActions.0.data.file', []);

        $this->assertSame([], $this->temporaryUploads());
    }

    public function test_closing_or_cancelling_the_dialog_forgets_the_file(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->mountAction(ImportItemsAction::NAME)
            ->setActionData(['file' => $this->upload([$this->importRow()])])
            ->call('unmountAction')
            ->assertSet('mountedActions', []);

        $this->assertSame([], $this->temporaryUploads());

        // As the dialog's close button and Escape send it
        Livewire::test(ListInventoryItems::class)
            ->mountAction(ImportItemsAction::NAME)
            ->setActionData(['file' => $this->upload([$this->importRow()])])
            ->call('unmountAction', false);

        $this->assertSame([], $this->temporaryUploads());
        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_the_file_is_previewed_once_per_request(): void
    {
        $calls = 0;
        $real = app(ItemImportServiceInterface::class);
        $this->app->instance(ItemImportServiceInterface::class, new class($real, $calls) implements ItemImportServiceInterface
        {
            public function __construct(private readonly ItemImportServiceInterface $real, private int &$calls) {}

            public function preview(SpreadsheetDTO $sheet): ItemImportPreviewDTO
            {
                $this->calls++;

                return $this->real->preview($sheet);
            }

            public function import(SpreadsheetDTO $sheet, ?string $actorId): ItemImportResultDTO
            {
                return $this->real->import($sheet, $actorId);
            }
        });

        $page = Livewire::test(ListInventoryItems::class)
            ->mountAction(ImportItemsAction::NAME)
            ->setActionData(['file' => $this->upload([$this->importRow()])]);
        $this->dialogHtml($page);
        $this->submitDisabled($page);

        $this->assertSame(1, $calls);
    }

    /**
     * @return iterable<string, array{0: ItemImportPreviewDTO, 1: string, 2?: array<string, string>}>
     */
    public static function refusals(): iterable
    {
        $totals = new InventoryTotalsDTO(1, 1, Money::zero(), 1);
        $none = new InventoryTotalsDTO(0, 0, Money::zero(), 0);

        yield 'errors in the rows' => [new ItemImportPreviewDTO([new ItemImportProblemDTO(2, ImportColumn::Quantity, ImportProblem::Required)], [], [], [], [], [], $none), 'not_imported_body'];
        yield 'missing columns' => [new ItemImportPreviewDTO([], [ImportColumn::Location], [], [], [], [], $none), 'not_imported_columns_body'];
        yield 'nothing to import' => [new ItemImportPreviewDTO([], [], [], [], [], [], $none), 'not_imported_empty_body'];
        yield 'too much value' => [new ItemImportPreviewDTO([], [], [], [], [], [], $totals, totalTooHigh: true), 'not_imported_total_body'];
        yield 'today refused' => [new ItemImportPreviewDTO([], [], [], [], [], [], $totals, DateRefusal::Future), 'not_imported_date_body', [
            'reason' => 'inventory::messages.items.movements.validation.occurred_on.future',
        ]];
    }

    /**
     * @param  array<string, string>  $replaceKeys
     */
    #[DataProvider('refusals')]
    public function test_each_reason_nothing_was_imported_has_its_own_words(ItemImportPreviewDTO $preview, string $key, array $replaceKeys = []): void
    {
        $this->app->instance(ItemImportServiceInterface::class, new readonly class($preview) implements ItemImportServiceInterface
        {
            public function __construct(private ItemImportPreviewDTO $preview) {}

            public function preview(SpreadsheetDTO $sheet): ItemImportPreviewDTO
            {
                return $this->preview;
            }

            public function import(SpreadsheetDTO $sheet, ?string $actorId): ItemImportResultDTO
            {
                return new ItemImportResultDTO(false, $this->preview);
            }
        });

        $replace = array_map(static fn (string $translationKey): string => (string) __($translationKey), $replaceKeys);

        Livewire::test(ListInventoryItems::class)
            ->callAction(ImportItemsAction::NAME, data: ['file' => $this->upload([$this->importRow()])])
            ->assertNotified(Notification::make()
                ->warning()
                ->title(__('inventory::messages.import.notifications.not_imported_title'))
                ->body(__('inventory::messages.import.notifications.'.$key, $replace))
                ->persistent());

        $this->assertSame([], $this->temporaryUploads());
    }

    public function test_an_import_on_a_day_the_inventory_is_closed_names_the_closing_day(): void
    {
        $this->aClosing(['closed_on' => '2026-06-15', 'label' => 'Cierre de hoy']);

        Livewire::test(ListInventoryItems::class)
            ->callAction(ImportItemsAction::NAME, data: ['file' => $this->upload([$this->importRow()])])
            ->assertNotified(Notification::make()
                ->warning()
                ->title(__('inventory::messages.import.notifications.not_imported_title'))
                ->body(__('inventory::messages.import.notifications.not_imported_date_body', [
                    'reason' => __('inventory::messages.items.movements.validation.occurred_on.closed', ['date' => '15/06/2026']),
                ]))
                ->persistent());

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_a_file_too_large_is_refused_with_the_size_the_import_takes(): void
    {
        $page = Livewire::test(ListInventoryItems::class)
            ->callAction(ImportItemsAction::NAME, data: ['file' => UploadedFile::fake()->create('inventario.csv', 3 * 1024, 'text/csv')])
            ->assertHasActionErrors(['file']);

        $this->assertContains(__('inventory::messages.import.fields.file_too_large', ['size' => '2 MB']), $page->errors()->all());
        $this->assertSame([], $this->temporaryUploads());
    }

    public function test_the_preview_names_each_problem_by_row_and_column_without_the_cell(): void
    {
        $page = Livewire::test(ListInventoryItems::class)
            ->mountAction(ImportItemsAction::NAME)
            ->setActionData(['file' => $this->upload([
                $this->importRow(['Categoría' => 'Juegos de mesa', 'Ubicación' => 'Armario']),
                $this->importRow(['Cantidad' => 'QX-cell-marker']),
            ])]);
        $html = $this->dialogHtml($page);

        $this->assertStringContainsString(e(__('inventory::messages.import.preview.problem', [
            'row' => 3,
            'column' => __('inventory::messages.import.columns.quantity'),
            'problem' => __('inventory::messages.import.problems.not_a_whole_number'),
        ])), $html);
        $this->assertStringNotContainsString('QX-cell-marker', $html);
        $this->assertStringContainsString('Juegos de mesa', $html);
        $this->assertStringContainsString('Armario', $html);
        $this->assertTrue($this->submitDisabled($page));
    }

    public function test_the_preview_of_a_valid_file_shows_its_totals_and_lets_it_be_imported(): void
    {
        $page = Livewire::test(ListInventoryItems::class)
            ->mountAction(ImportItemsAction::NAME)
            ->setActionData(['file' => $this->upload([
                $this->importRow(['Cantidad' => '10', 'Valor por unidad' => '12,50']),
                $this->importRow(['Cantidad' => '2']),
            ])]);
        $html = $this->dialogHtml($page);

        $this->assertStringContainsString('2 bienes', $html);
        $this->assertStringContainsString('12 unidades', $html);
        $this->assertStringContainsString('125,00 €', $html);
        $this->assertStringContainsString('1 sin valorar', $html);
        $this->assertFalse($this->submitDisabled($page));
    }

    public function test_the_template_has_every_column_and_an_example_the_import_accepts(): void
    {
        $path = $this->importFile(ImportItemsAction::templateBytes());
        $sheet = $this->sheet($path);

        $this->assertSame($this->importHeaders(), $sheet->headers);
        $this->assertCount(1, $sheet->rows);
        $this->assertTrue(app(ItemImportServiceInterface::class)->preview($sheet)->canImport());
    }

    public function test_the_template_downloads_as_an_xlsx(): void
    {
        $response = ImportItemsAction::downloadTemplate();

        $this->assertNotNull($response);
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_a_template_download_forged_without_managing_gives_nothing(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        $this->assertNull(ImportItemsAction::downloadTemplate());
    }

    public function test_a_template_the_writer_cannot_build_is_a_notification_not_an_error(): void
    {
        $this->app->instance(SpreadsheetWriterInterface::class, new class implements SpreadsheetWriterInterface
        {
            public function write(SpreadsheetTemplateDTO $template): string
            {
                throw new SpreadsheetWriteException('The temporary folder cannot be written');
            }
        });

        $this->assertNull(ImportItemsAction::downloadTemplate());
    }

    public function test_the_import_is_not_marked_as_reading_but_the_template_is(): void
    {
        $this->assertFalse(ReadOnlyActions::allows(ImportItemsAction::make()));
        $this->assertTrue(ReadOnlyActions::allows(ImportItemsAction::templateAction()));
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    private function upload(array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('inventario.csv', (string) file_get_contents($this->importCsv($rows)));
    }

    /**
     * A file in Livewire's temporary uploads, as the dialog's field holds it
     *
     * @param  list<array<string, string>>  $rows
     */
    private function temporaryUpload(array $rows): TemporaryUploadedFile
    {
        $name = Str::random(40).'.csv';
        FileUploadConfiguration::storage()->putFileAs(FileUploadConfiguration::path(), $this->upload($rows), $name);

        return TemporaryUploadedFile::createFromLivewire($name);
    }

    /**
     * @return list<string>
     */
    private function temporaryUploads(): array
    {
        // The upload and the file Livewire keeps beside it with its name and size
        return array_values(FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::path()));
    }

    /**
     * Filament draws action modals outside the component's HTML: render the dialog itself
     *
     * @param  Testable<ListInventoryItems>  $page
     */
    private function dialogHtml(Testable $page): string
    {
        return $page->instance()->getSchema('mountedActionSchema0')?->toHtml() ?? '';
    }

    /**
     * @param  Testable<ListInventoryItems>  $page
     */
    private function submitDisabled(Testable $page): bool
    {
        // A fresh action, as when the dialog's buttons are drawn: only the page's mounted state is filled in
        $action = ImportItemsAction::make()->livewire($page->instance());

        return $action->getModalSubmitAction()?->isDisabled() ?? true;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Application\Spreadsheets\DTOs\SpreadsheetTemplateDTO;
use App\Application\Spreadsheets\Services\SpreadsheetWriterInterface;
use App\Domain\Spreadsheets\Exceptions\SpreadsheetWriteException;
use App\Filament\Impersonation\ReadOnlyActions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\Services\ItemImportServiceInterface;
use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Filament\Actions\ImportItemsAction;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\WritesImportFiles;
use PDOException;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Importar» on the inventory list: only with `inventory.manage`, checked again when it runs;
 * the uploaded file is previewed, imported all or nothing and deleted whatever the outcome.
 */
final class ImportItemsActionTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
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

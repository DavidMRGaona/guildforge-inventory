<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Filament\Impersonation\ReadOnlyActions;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ListInventoryClosings;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ViewInventoryClosing;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Filament\Support\ExportActions;
use Modules\Inventory\Infrastructure\Export\XlsxInventoryExport;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Exportar» on the inventory (what the list shows, with its filters and search) and on each
 * closing (its copy), as `.xlsx` or `.csv`, and «Imprimir» on a closing: only with
 * `inventory.view_any`, and also while an administrator only looks, since they only read.
 */
final class ExportActionsTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryClosings;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private UserModel $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class, InventoryClosingResource::class]);
        $this->travelTo('2026-06-15 10:00:00');
        $this->aCategory();
        $this->aLocation();
        $this->viewer = $this->userWith(InventoryPermissions::VIEW_ANY);
        $this->viewer->forceFill(['name' => 'Ana Ejemplo', 'display_name' => 'Ana'])->save();
        $this->actingAs($this->viewer);
    }

    public function test_the_inventory_exports_what_the_list_shows_by_default(): void
    {
        $this->anItem(['name' => 'Sillas']);
        $this->anItem(['name' => 'Mesa']);
        $this->anItem(['name' => 'Rota', 'quantity' => 0]);

        $list = Livewire::test(ListInventoryItems::class)
            ->callAction(ExportActions::CSV)
            ->assertFileDownloaded('inventario-2026-06-15.csv');

        $this->assertSame(['Mesa', 'Sillas'], $this->names($list));
    }

    public function test_the_export_follows_the_filters_of_the_list(): void
    {
        $this->anItem(['name' => 'Sillas']);
        $this->anItem(['name' => 'Rota', 'quantity' => 0]);
        $this->anItem(['name' => 'Sin valor', 'unit_value' => null]);
        $this->anItem(['name' => 'Valorada', 'unit_value' => '10.00']);

        $retired = Livewire::test(ListInventoryItems::class)
            ->filterTable('status', 'retired')
            ->callAction(ExportActions::CSV);
        $this->assertSame(['Rota'], $this->names($retired));

        $unvalued = Livewire::test(ListInventoryItems::class)
            ->filterTable('missing', 'value')
            ->callAction(ExportActions::CSV);
        $this->assertSame(['Sillas', 'Sin valor'], $this->names($unvalued));
    }

    public function test_the_export_follows_the_search_of_the_list(): void
    {
        $this->anItem(['name' => 'Sillas plegables']);
        $this->anItem(['name' => 'Mesa de juego']);

        $list = Livewire::test(ListInventoryItems::class)
            ->searchTable('Mesa')
            ->callAction(ExportActions::CSV);

        $this->assertSame(['Mesa de juego'], $this->names($list));
    }

    public function test_the_inventory_also_exports_to_excel(): void
    {
        $this->anItem();

        Livewire::test(ListInventoryItems::class)
            ->callAction(ExportActions::XLSX)
            ->assertFileDownloaded('inventario-2026-06-15.xlsx');
    }

    public function test_a_file_that_cannot_be_written_shows_a_notice_and_downloads_nothing(): void
    {
        $this->anItem();
        $closing = $this->closingWithCopy();
        // openspout cannot write its parts in a folder that does not exist
        $this->app->instance(XlsxInventoryExport::class, new XlsxInventoryExport(sys_get_temp_dir().'/inventory-export-missing-'.uniqid()));

        $list = Livewire::test(ListInventoryItems::class)
            ->callAction(ExportActions::XLSX)
            ->assertNotified('No se ha podido generar el archivo: inténtalo de nuevo.');
        $this->assertNull($this->download($list));

        $page = Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->callAction(ExportActions::XLSX)
            ->assertNotified('No se ha podido generar el archivo: inténtalo de nuevo.');
        $this->assertNull($this->download($page));
    }

    public function test_a_closing_exports_its_copy_from_its_page(): void
    {
        $item = $this->anItem(['name' => 'Mesa de juego']);
        $closing = $this->closingWithCopy(['item_id' => $item->id, 'name' => 'Mesa de juego']);
        $item->update(['name' => 'Mesa renombrada']);

        $page = Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->callAction(ExportActions::CSV)
            ->assertFileDownloaded('inventario-ejercicio-2025.csv');

        $this->assertSame(['Mesa de juego'], $this->names($page));

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->callAction(ExportActions::XLSX)
            ->assertFileDownloaded('inventario-ejercicio-2025.xlsx');
    }

    public function test_a_closing_exports_its_copy_from_the_menu_of_the_list(): void
    {
        $closing = $this->closingWithCopy(['name' => 'Dados']);

        $list = Livewire::test(ListInventoryClosings::class)
            ->callAction(TestAction::make(ExportActions::CSV)->table($closing))
            ->assertFileDownloaded('inventario-ejercicio-2025.csv');

        $this->assertSame(['Dados'], $this->names($list));

        Livewire::test(ListInventoryClosings::class)
            ->callAction(TestAction::make(ExportActions::XLSX)->table($closing))
            ->assertFileDownloaded('inventario-ejercicio-2025.xlsx');
    }

    public function test_print_opens_the_printable_view_in_a_new_tab(): void
    {
        $closing = $this->closingWithCopy();
        $url = InventoryClosingResource::getUrl('print', ['record' => $closing]);

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->assertActionVisible(ExportActions::PRINT)
            ->assertActionHasUrl(ExportActions::PRINT, $url)
            ->assertActionShouldOpenUrlInNewTab(ExportActions::PRINT);

        Livewire::test(ListInventoryClosings::class)
            ->assertActionVisible(TestAction::make(ExportActions::PRINT)->table($closing))
            ->assertActionHasUrl(TestAction::make(ExportActions::PRINT)->table($closing), $url);
    }

    public function test_managing_the_inventory_without_seeing_it_exports_nothing(): void
    {
        $this->anItem();
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));

        Livewire::test(ListInventoryItems::class)
            ->assertActionHidden(ExportActions::CSV)
            ->assertActionHidden(ExportActions::XLSX);

        $this->assertFalse(Gate::allows('export', InventoryItemModel::class));
    }

    public function test_closing_the_inventory_without_seeing_it_exports_and_prints_nothing(): void
    {
        $closing = $this->closingWithCopy();
        $this->actingAs($this->userWith(InventoryPermissions::CLOSE));

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->assertActionHidden(ExportActions::CSV)
            ->assertActionHidden(ExportActions::XLSX)
            ->assertActionHidden(ExportActions::PRINT);

        Livewire::test(ListInventoryClosings::class)
            ->assertActionHidden(TestAction::make(ExportActions::CSV)->table($closing))
            ->assertActionHidden(TestAction::make(ExportActions::XLSX)->table($closing))
            ->assertActionHidden(TestAction::make(ExportActions::PRINT)->table($closing));

        // Filament refuses to run a hidden action; the policy says no all the same
        $this->assertFalse(Gate::allows('export', $closing));
        $this->assertFalse(Gate::allows('export', InventoryItemModel::class));
    }

    public function test_without_permissions_nothing_is_reached(): void
    {
        $closing = $this->closingWithCopy();
        $this->actingAs($this->userWith());

        Livewire::test(ListInventoryItems::class)->assertForbidden();
        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])->assertForbidden();
    }

    public function test_exporting_works_while_an_administrator_only_looks(): void
    {
        $this->anItem(['name' => 'Sillas']);
        $closing = $this->closingWithCopy(['name' => 'Dados']);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $this->viewer, ImpersonationMode::ReadOnly, 'log-id');

        $items = Livewire::test(ListInventoryItems::class)
            ->callAction(ExportActions::CSV)
            ->assertFileDownloaded('inventario-2026-06-15.csv');
        $this->assertSame(['Sillas'], $this->names($items));

        Livewire::test(ListInventoryItems::class)
            ->callAction(ExportActions::XLSX)
            ->assertFileDownloaded('inventario-2026-06-15.xlsx');

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->callAction(ExportActions::XLSX)
            ->assertFileDownloaded('inventario-ejercicio-2025.xlsx');

        Livewire::test(ListInventoryClosings::class)
            ->callAction(TestAction::make(ExportActions::CSV)->table($closing))
            ->assertFileDownloaded('inventario-ejercicio-2025.csv');
    }

    public function test_every_export_and_print_action_is_marked_as_only_reading(): void
    {
        $closing = $this->closingWithCopy();
        $items = Livewire::test(ListInventoryItems::class)->instance();
        $page = Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])->instance();
        $list = Livewire::test(ListInventoryClosings::class)->instance();
        $this->assertInstanceOf(ListInventoryItems::class, $items);
        $this->assertInstanceOf(ViewInventoryClosing::class, $page);
        $this->assertInstanceOf(ListInventoryClosings::class, $list);

        foreach ([ExportActions::CSV, ExportActions::XLSX] as $name) {
            $this->assertReadsOnly($items->getAction($name));
            $this->assertReadsOnly($page->getAction($name));
            $this->assertReadsOnly($list->getTable()->getAction($name));
        }

        $this->assertReadsOnly($page->getAction(ExportActions::PRINT));
        $this->assertReadsOnly($list->getTable()->getAction(ExportActions::PRINT));
    }

    /**
     * @param  array<string, mixed>  $copy
     */
    private function closingWithCopy(array $copy = []): InventoryClosingModel
    {
        $closing = $this->anApprovedClosing('2025-12-31');

        InventoryClosingItemModel::query()->create([
            'closing_id' => $closing->id,
            'name' => 'Sillas plegables',
            'category_name' => 'Mobiliario',
            'location_name' => 'Local',
            'quantity' => 2,
            'condition' => 'good',
            'acquisition_type' => 'purchase',
            'unit_value' => '50.00',
            'total_value_cents' => 10_000,
            ...$copy,
        ]);

        return $closing;
    }

    /**
     * What Livewire was told to download, if anything
     *
     * @param  Testable<covariant \Livewire\Component>  $testable
     */
    private function download(Testable $testable): mixed
    {
        // The effects of the last request are only kept on the component's state
        $effects = (fn (): array => $this->lastState->getEffects())->call($testable);

        return $effects['download'] ?? null;
    }

    private function assertReadsOnly(?Action $action): void
    {
        $this->assertInstanceOf(Action::class, $action);
        $this->assertTrue(ReadOnlyActions::allows($action), $action->getName().' is not marked as only reading');
    }

    /**
     * The names in the first column of the CSV downloaded, without its header
     *
     * @param  Testable<covariant \Livewire\Component>  $testable
     * @return list<string>
     */
    private function names(Testable $testable): array
    {
        $content = data_get($this->download($testable), 'content');
        $this->assertIsString($content);
        $csv = base64_decode($content, true);
        $this->assertIsString($csv);
        $this->assertStringStartsWith("\u{FEFF}", $csv);

        $stream = fopen('php://temp', 'r+b');
        $this->assertIsResource($stream);
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $names = [];
        fgetcsv($stream, separator: ';', escape: '');

        while (($row = fgetcsv($stream, separator: ';', escape: '')) !== false) {
            $names[] = (string) $row[0];
        }

        fclose($stream);

        return $names;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Application\Services\SiteBrandingServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\PrintInventoryClosing;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A closing on paper, for the general assembly: the site's name, the closing's data and approval,
 * its copy of the items by category with subtotals, the grand total and the items without value,
 * and room for the secretary's signature and the president's «Vº Bº». Only with
 * `inventory.view_any`; whoever closed and approved it by public name only.
 */
final class ClosingPrintTest extends ModuleTestCase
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
        $this->viewer = $this->userWith(InventoryPermissions::VIEW_ANY);
        $this->viewer->forceFill(['name' => 'Bea Ejemplo', 'display_name' => 'Bea'])->save();
        $this->actingAs($this->viewer);
    }

    public function test_it_has_its_own_page_on_the_closing(): void
    {
        $closing = $this->aClosing();

        $this->assertArrayHasKey('print', InventoryClosingResource::getPages());
        $this->assertSame(
            InventoryClosingResource::getUrl('view', ['record' => $closing]).'/imprimir',
            InventoryClosingResource::getUrl('print', ['record' => $closing]),
        );
    }

    public function test_it_shows_the_closing_and_its_approval(): void
    {
        $closer = UserModel::factory()->create(['name' => 'Ana Cuenta', 'display_name' => 'Ana Pública']);
        $approver = UserModel::factory()->create(['name' => 'Luis Cuenta', 'display_name' => 'Luis Público']);
        $approver->delete();
        $closing = $this->anApprovedClosing('2025-12-31', [
            'approved_on' => '2026-03-14',
            'approval_reference' => 'Acta de la asamblea ordinaria de 2026',
            'closed_by' => $closer->id,
            'approved_by' => $approver->id,
        ]);

        $response = $this->printPage($closing)->assertOk();

        $response->assertSee(app(SiteBrandingServiceInterface::class)->siteName());
        $response->assertSee('Ejercicio 2025');
        $response->assertSee('31/12/2025');
        $response->assertSee('Aprobado');
        $response->assertSee('14/03/2026');
        $response->assertSee('Acta de la asamblea ordinaria de 2026');
        // Public names only, deactivated accounts included; never the account name
        $response->assertSee('Ana Pública');
        $response->assertSee('Luis Público');
        $response->assertDontSee('Ana Cuenta');
        $response->assertDontSee('Luis Cuenta');
        // Room for the signatures
        $response->assertSeeInOrder(['Firma de la secretaría', 'Vº Bº de la presidencia']);
        $response->assertSee('@media print', false);
    }

    public function test_a_closing_not_approved_yet_says_so(): void
    {
        $closing = $this->aClosing();

        $response = $this->printPage($closing)->assertOk();

        $response->assertSee('Sin aprobar');
        $response->assertSee('Sin autor registrado');
        $response->assertDontSee('Acta');
    }

    public function test_the_copy_is_listed_by_category_with_subtotals_the_grand_total_and_the_unvalued_items(): void
    {
        $closing = $this->aClosing(['items_count' => 3, 'units_count' => 8, 'total_value_cents' => 251_910, 'unvalued_count' => 1]);
        $this->copy($closing, ['name' => 'Sillas plegables', 'category_name' => 'Mobiliario', 'location_name' => 'Local', 'quantity' => 4, 'unit_value' => '12.50', 'total_value_cents' => 5_000]);
        $this->copy($closing, ['name' => 'Armario viejo', 'category_name' => 'Mobiliario', 'location_name' => 'Almacén', 'quantity' => 2, 'unit_value' => null, 'total_value_cents' => null]);
        $this->copy($closing, ['name' => 'Juego de dados', 'category_name' => 'Juegos', 'location_name' => 'Local', 'quantity' => 2, 'unit_value' => '1234.55', 'total_value_cents' => 246_910]);

        $response = $this->printPage($closing)->assertOk();

        $response->assertSeeInOrder([
            'Juegos',
            'Juego de dados',
            '1.234,55 €',
            '2.469,10 €',
            'Total de «Juegos»',
            '2.469,10 €',
            'Mobiliario',
            'Armario viejo',
            'Almacén',
            'Sin valorar',
            'Sillas plegables',
            '12,50 €',
            '50,00 €',
            'Total de «Mobiliario»',
            '6',
            '50,00 €',
            'Total general',
            '8',
            '2.519,10 €',
        ]);
        $response->assertSee('1 bien sin valorar');
        $response->assertDontSee('Ana Ejemplo');
    }

    public function test_totals_out_of_range_never_break_the_page(): void
    {
        $closing = $this->aClosing();
        $half = intdiv(PHP_INT_MAX, 2) + 1;
        $this->copy($closing, ['name' => 'Uno', 'total_value_cents' => $half]);
        $this->copy($closing, ['name' => 'Otro', 'total_value_cents' => $half]);

        $this->printPage($closing)
            ->assertOk()
            ->assertSee('Fuera de rango');
    }

    public function test_an_empty_closing_says_it_has_no_items(): void
    {
        $this->printPage($this->aClosing())
            ->assertOk()
            ->assertSee('Este cierre no tiene bienes.');
    }

    public function test_without_seeing_the_inventory_it_is_forbidden(): void
    {
        $closing = $this->aClosing();

        $this->actingAs($this->userWith());
        $this->printPage($closing)->assertForbidden();

        $this->actingAs($this->userWith(InventoryPermissions::CLOSE));
        $this->printPage($closing)->assertForbidden();

        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));
        $this->printPage($closing)->assertForbidden();
    }

    public function test_an_unknown_closing_is_not_found(): void
    {
        $this->get(InventoryClosingResource::getUrl('view', ['record' => (string) Str::uuid()]).'/imprimir')
            ->assertNotFound();
    }

    public function test_an_address_that_is_no_closing_id_is_not_found_rather_than_an_error(): void
    {
        $this->get(InventoryClosingResource::getUrl('view', ['record' => 'no-es-un-id']).'/imprimir')
            ->assertNotFound();
    }

    public function test_it_reads_while_an_administrator_only_looks_and_says_so_on_screen_only(): void
    {
        $closing = $this->aClosing();
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $this->viewer, ImpersonationMode::ReadOnly, 'log-id');

        Livewire::test(PrintInventoryClosing::class, ['record' => $closing->getKey()])
            ->assertOk()
            ->assertSee('Ejercicio 2025')
            ->assertSee('Estás impersonando a Bea (Solo mirar)')
            ->assertSeeHtml('class="impersonation"');
    }

    public function test_without_an_impersonation_there_is_no_notice(): void
    {
        $this->printPage($this->aClosing())
            ->assertOk()
            ->assertDontSee('Estás impersonando');
    }

    /**
     * @return TestResponse<Response>
     */
    private function printPage(InventoryClosingModel $closing): TestResponse
    {
        return $this->get(InventoryClosingResource::getUrl('print', ['record' => $closing]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function copy(InventoryClosingModel $closing, array $attributes): void
    {
        InventoryClosingItemModel::query()->create([
            'closing_id' => $closing->id,
            'name' => 'Sillas plegables',
            'category_name' => 'Mobiliario',
            'location_name' => 'Local',
            'quantity' => 1,
            'condition' => 'good',
            'acquisition_type' => 'purchase',
            ...$attributes,
        ]);
    }
}

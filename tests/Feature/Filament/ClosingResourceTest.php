<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Filament\Support\PanelNavigationGroup;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\Services\ClosingServiceInterface;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ListInventoryClosings;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ViewInventoryClosing;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Support\ClosingActions;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Asociación → Inventario → Cierres del inventario»: seen with `inventory.view_any` (or
 * `inventory.close`), closed, reopened and approved with `inventory.close` only. An approved
 * closing is final, whatever the page is sent.
 */
final class ClosingResourceTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryClosings;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private UserModel $closer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class, InventoryClosingResource::class]);
        $this->travelTo('2026-06-15 10:00:00');
        $this->aCategory();
        $this->aLocation();
        $this->closer = $this->userWith(InventoryPermissions::CLOSE);
        $this->actingAs($this->closer);
    }

    public function test_it_sits_under_the_inventory_in_the_association_group(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), InventoryClosingResource::getNavigationGroup());
        $this->assertSame('Cierres del inventario', InventoryClosingResource::getNavigationLabel());
        $this->assertSame('cierre del inventario', InventoryClosingResource::getModelLabel());
        $this->assertSame('cierres-del-inventario', InventoryClosingResource::getSlug());
        $this->assertSame(['index', 'view', 'print'], array_keys(InventoryClosingResource::getPages()));
    }

    public function test_it_hangs_from_the_inventory_only_for_whoever_sees_the_items(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));
        $this->assertSame(InventoryItemResource::getNavigationLabel(), InventoryClosingResource::getNavigationParentItem());

        // With only the closing permission «Inventario» is not shown, and Filament would hide its child
        $this->actingAs($this->userWith(InventoryPermissions::CLOSE));
        $this->assertNull(InventoryClosingResource::getNavigationParentItem());
        $items = InventoryClosingResource::getNavigationItems();
        $this->assertCount(1, $items);
        $this->assertNull($items[0]->getParentItem());
        $this->assertTrue($items[0]->isVisible());
        $this->assertFalse(InventoryItemResource::canViewAny());
    }

    public function test_without_permissions_the_closings_stay_out_of_reach(): void
    {
        $closing = $this->aClosing();
        $this->actingAs($this->userWith());

        $this->assertFalse(InventoryClosingResource::canViewAny());
        Livewire::test(ListInventoryClosings::class)->assertForbidden();
        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])->assertForbidden();
    }

    public function test_managing_the_inventory_gives_nothing_here(): void
    {
        $closing = $this->aClosing();
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));

        $this->assertFalse(InventoryClosingResource::canViewAny());
        Livewire::test(ListInventoryClosings::class)->assertForbidden();
        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])->assertForbidden();
    }

    public function test_seeing_the_inventory_lists_the_closings_and_changes_nothing(): void
    {
        $closing = $this->aClosing();
        $approved = $this->anApprovedClosing('2024-12-31');
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        $this->assertTrue(InventoryClosingResource::canViewAny());
        $this->assertFalse(InventoryClosingResource::canCreate());
        $this->assertFalse(InventoryClosingResource::canEdit($closing));
        $this->assertFalse(InventoryClosingResource::canDelete($closing));

        Livewire::test(ListInventoryClosings::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$closing, $approved])
            ->assertActionHidden(ClosingActions::CLOSE)
            ->assertTableActionHidden(ClosingActions::REOPEN, $closing)
            ->assertTableActionHidden(ClosingActions::APPROVE, $closing);
        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->assertOk()
            ->assertActionHidden(ClosingActions::REOPEN)
            ->assertActionHidden(ClosingActions::APPROVE);

        $this->anItem();
        $this->tryAll([
            fn () => Livewire::test(ListInventoryClosings::class)->callAction(ClosingActions::CLOSE, data: ['label' => 'Ejercicio 2026', 'closed_on' => '2026-06-15']),
            fn () => Livewire::test(ListInventoryClosings::class)->callAction(TestAction::make(ClosingActions::REOPEN)->table($closing), data: ['confirmation' => true]),
            fn () => Livewire::test(ListInventoryClosings::class)->callAction(TestAction::make(ClosingActions::APPROVE)->table($closing), data: $this->approval()),
            fn () => Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])->callAction(ClosingActions::APPROVE, data: $this->approval()),
        ]);

        $this->assertSame(2, InventoryClosingModel::query()->count());
        $this->assertSame('closed', $closing->refresh()->status);
    }

    public function test_closing_the_inventory_sees_the_closings_and_acts_on_them(): void
    {
        $closing = $this->aClosing();

        $this->assertTrue(InventoryClosingResource::canViewAny());
        $this->assertFalse(InventoryClosingResource::canCreate());
        $this->assertFalse(InventoryClosingResource::canEdit($closing));
        $this->assertFalse(InventoryClosingResource::canDelete($closing));

        Livewire::test(ListInventoryClosings::class)
            ->assertOk()
            ->assertActionVisible(ClosingActions::CLOSE)
            ->assertTableActionVisible(ClosingActions::REOPEN, $closing)
            ->assertTableActionVisible(ClosingActions::APPROVE, $closing);
    }

    public function test_closing_copies_the_inventory_and_opens_the_closing(): void
    {
        $this->anItem(['name' => 'Sillas', 'quantity' => 4, 'unit_value' => '10.00', 'acquired_on' => '2025-03-01']);

        $page = Livewire::test(ListInventoryClosings::class)
            ->callAction(ClosingActions::CLOSE, data: ['label' => 'Ejercicio 2025', 'closed_on' => '2025-12-31'])
            ->assertHasNoActionErrors();

        $closing = InventoryClosingModel::query()->sole();
        $page->assertRedirect(InventoryClosingResource::getUrl('view', ['record' => $closing]));
        $this->assertSame('Ejercicio 2025', $closing->label);
        $this->assertSame($this->closer->id, $closing->closed_by);
        $this->assertSame(1, InventoryClosingItemModel::query()->count());
    }

    public function test_the_closing_day_offered_is_the_end_of_last_year_until_june_and_today_after(): void
    {
        $this->travelTo('2026-06-30 10:00:00');
        Livewire::test(ListInventoryClosings::class)
            ->mountAction(ClosingActions::CLOSE)
            ->assertActionDataSet(['closed_on' => '2025-12-31']);

        $this->travelTo('2026-07-01 09:00:00');
        Livewire::test(ListInventoryClosings::class)
            ->mountAction(ClosingActions::CLOSE)
            ->assertActionDataSet(['closed_on' => '2026-07-01']);
    }

    public function test_the_preview_tells_the_totals_and_warns_of_what_the_closing_reconstructs(): void
    {
        $item = $this->anItem(['name' => 'Sillas', 'quantity' => 1, 'initial_quantity' => 4, 'unit_value' => '10.00']);
        $this->aMovement($item, 'retired', '2026-02-01', ['quantity_delta' => -3, 'retirement_reason' => 'lost']);
        $this->anItem(['name' => 'Proyector', 'acquired_on' => '2026-01-10']);
        $this->anItem(['name' => 'Dados', 'quantity' => 2]);

        $page = Livewire::test(ListInventoryClosings::class)
            ->mountAction(ClosingActions::CLOSE)
            ->setActionData(['label' => 'Ejercicio 2025', 'closed_on' => '2025-12-31']);
        $html = $this->dialogHtml($page);

        $this->assertStringContainsString('2 bienes', $html);
        $this->assertStringContainsString('6 unidades', $html);
        $this->assertStringContainsString('40,00 €', $html);
        $this->assertStringContainsString('1 sin valorar', $html);
        $this->assertStringContainsString('Sillas', $html);
        $this->assertStringContainsString('Proyector', $html);
        $this->assertSame(0, InventoryClosingModel::query()->count());
    }

    public function test_a_closing_refused_says_why_on_its_field(): void
    {
        $this->anApprovedClosing('2025-12-31', ['label' => 'Ejercicio 2025']);

        Livewire::test(ListInventoryClosings::class)
            ->callAction(ClosingActions::CLOSE, data: ['label' => 'ejercicio 2025', 'closed_on' => '2025-12-31'])
            ->assertHasActionErrors(['label', 'closed_on']);

        Livewire::test(ListInventoryClosings::class)
            ->callAction(ClosingActions::CLOSE, data: ['label' => 'Ejercicio 2026', 'closed_on' => '2026-06-16'])
            ->assertHasActionErrors(['closed_on']);

        $this->assertSame(1, InventoryClosingModel::query()->count());
    }

    public function test_closing_again_waits_for_the_closing_not_yet_approved(): void
    {
        $this->aClosing();

        $this->assertTrue(ClosingActions::close()->livewire(Livewire::test(ListInventoryClosings::class)->instance())->isDisabled());

        try {
            Livewire::test(ListInventoryClosings::class)
                ->callAction(ClosingActions::CLOSE, data: ['label' => 'Ejercicio 2026', 'closed_on' => '2026-06-15']);
        } catch (\Throwable) {
            // Refused either way
        }

        $this->assertSame(1, InventoryClosingModel::query()->count());
    }

    public function test_reopening_needs_the_confirmation_box_and_deletes_the_copy(): void
    {
        $this->anItem();
        $closing = app(ClosingServiceInterface::class)->close('Ejercicio 2025', '2025-12-31', null);
        $model = InventoryClosingModel::query()->findOrFail($closing->id);

        Livewire::test(ListInventoryClosings::class)
            ->callAction(TestAction::make(ClosingActions::REOPEN)->table($model), data: ['confirmation' => false])
            ->assertHasActionErrors(['confirmation' => 'accepted']);
        $this->assertModelExists($model);

        Livewire::test(ListInventoryClosings::class)
            ->callAction(TestAction::make(ClosingActions::REOPEN)->table($model), data: ['confirmation' => true])
            ->assertHasNoActionErrors();

        $this->assertModelMissing($model);
        $this->assertSame(0, InventoryClosingItemModel::query()->count());
    }

    public function test_reopening_from_the_closing_page_goes_back_to_the_list(): void
    {
        $closing = $this->aClosing();

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->callAction(ClosingActions::REOPEN, data: ['confirmation' => true])
            ->assertRedirect(InventoryClosingResource::getUrl('index'));

        $this->assertModelMissing($closing);
    }

    public function test_approving_needs_the_box_the_day_and_the_minutes(): void
    {
        $closing = $this->aClosing();

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->callAction(ClosingActions::APPROVE, data: ['approved_on' => null, 'approval_reference' => '', 'confirmation' => false])
            ->assertHasActionErrors(['approved_on' => 'required', 'approval_reference' => 'required', 'confirmation' => 'accepted']);

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->callAction(ClosingActions::APPROVE, data: [...$this->approval(), 'approved_on' => '2025-12-30'])
            ->assertHasActionErrors(['approved_on']);
        $this->assertSame('closed', $closing->refresh()->status);

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->callAction(ClosingActions::APPROVE, data: $this->approval())
            ->assertHasNoActionErrors();

        $closing->refresh();
        $this->assertSame('approved', $closing->status);
        $this->assertSame('2026-03-20', $closing->approved_on?->format('Y-m-d'));
        $this->assertSame('Acta de la asamblea ordinaria', $closing->approval_reference);
        $this->assertSame($this->closer->id, $closing->approved_by);
    }

    public function test_an_approved_closing_cannot_be_reopened_or_approved_again_whatever_the_page_is_sent(): void
    {
        $closing = $this->anApprovedClosing('2025-12-31');

        Livewire::test(ListInventoryClosings::class)
            ->assertTableActionHidden(ClosingActions::REOPEN, $closing)
            ->assertTableActionHidden(ClosingActions::APPROVE, $closing);
        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->assertActionHidden(ClosingActions::REOPEN)
            ->assertActionHidden(ClosingActions::APPROVE);

        $this->tryAll([
            fn () => Livewire::test(ListInventoryClosings::class)->callAction(TestAction::make(ClosingActions::REOPEN)->table($closing), data: ['confirmation' => true]),
            fn () => Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])->callAction(ClosingActions::REOPEN, data: ['confirmation' => true]),
            fn () => Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])->callAction(ClosingActions::APPROVE, data: [...$this->approval(), 'approval_reference' => 'Otra acta']),
            // The action as it was drawn while the closing still waited, run after its approval
            fn () => Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
                ->set('mountedActions', [['name' => ClosingActions::REOPEN, 'arguments' => [], 'context' => [], 'data' => ['confirmation' => true]]])
                ->call('callMountedAction'),
        ]);

        $this->assertModelExists($closing);
        $closing->refresh();
        $this->assertSame('approved', $closing->status);
        $this->assertSame('Acta de la asamblea ordinaria', $closing->approval_reference);
    }

    public function test_a_closing_approved_while_its_dialog_was_open_is_refused_with_a_notice(): void
    {
        $closing = $this->aClosing();
        $page = Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->mountAction(ClosingActions::REOPEN)
            ->setActionData(['confirmation' => true]);

        $closing->forceFill(['status' => 'approved', 'approved_on' => '2026-03-01', 'approval_reference' => 'Acta'])->save();

        try {
            $page->callMountedAction();
        } catch (\Throwable) {
            // Refused either way
        }

        $this->assertModelExists($closing);
    }

    public function test_the_closing_page_shows_the_copy_grouped_by_category_with_its_totals(): void
    {
        $closing = $this->anApprovedClosing('2025-12-31', [
            'closed_by' => $this->closer->id,
            'items_count' => 3,
            'units_count' => 9,
            'total_value_cents' => 9100,
            'unvalued_count' => 1,
        ]);
        $this->closer->forceFill(['display_name' => 'Ana'])->save();
        foreach ([
            ['Sillas', 'Mobiliario', 4, '10.00', 4000],
            ['Mesas', 'Mobiliario', 2, '25.50', 5100],
            ['Dados', 'Juegos', 3, null, null],
        ] as [$name, $category, $quantity, $unit, $total]) {
            InventoryClosingItemModel::query()->create([
                'closing_id' => $closing->id,
                'name' => $name,
                'category_name' => $category,
                'location_name' => 'Local',
                'quantity' => $quantity,
                'condition' => 'good',
                'acquisition_type' => 'purchase',
                'unit_value' => $unit,
                'total_value_cents' => $total,
            ]);
        }

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->assertOk()
            ->assertSee('Ejercicio 2025')
            ->assertSee('Aprobado')
            ->assertSee('Acta de la asamblea ordinaria')
            ->assertSee('Ana')
            ->assertSeeInOrder(['Juegos', 'Dados', 'Sin valorar', 'Mobiliario', 'Mesas', '51,00 €', 'Sillas', '40,00 €', '91,00 €'])
            ->assertSee('91,00 €');
    }

    /**
     * @return array<string, mixed>
     */
    private function approval(): array
    {
        return ['approved_on' => '2026-03-20', 'approval_reference' => 'Acta de la asamblea ordinaria', 'confirmation' => true];
    }

    /**
     * @param  list<callable(): mixed>  $calls
     */
    private function tryAll(array $calls): void
    {
        foreach ($calls as $call) {
            try {
                $call();
            } catch (\Throwable) {
                // Refused either way
            }
        }
    }

    /**
     * @param  Testable<ListInventoryClosings>  $page
     */
    private function dialogHtml(Testable $page): string
    {
        // Filament draws action modals outside the component's HTML: render the dialog itself
        return $page->instance()->getSchema('mountedActionSchema0')?->toHtml() ?? '';
    }
}

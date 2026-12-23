<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Filament\Impersonation\ReadOnlyActions;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Enums\MovementRefusal;
use Modules\Inventory\Domain\Exceptions\MovementRefusedException;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Dar de baja», «Trasladar», «Ajustar recuento» and «Ver historial» on an item: the three that
 * change it need `inventory.manage`, and only while some unit is in force; the history is open to
 * whoever sees the inventory, also while an administrator only looks. Movements are never edited
 * or deleted from anywhere.
 */
final class ItemMovementActionsTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    private const array CHANGING_ACTIONS = ['retire', 'relocate', 'adjustCount'];

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private InventoryLocationModel $location;

    private InventoryLocationModel $store;

    private UserModel $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class]);
        $this->travelTo('2026-06-15 10:00:00');
        $this->aCategory();
        $this->location = $this->aLocation();
        $this->store = $this->aLocation('Almacén', 2);
        $this->manager = $this->userWith(InventoryPermissions::MANAGE);
        $this->manager->forceFill(['name' => 'Ana Ejemplo', 'display_name' => 'Ana'])->save();
        $this->actingAs($this->manager);
    }

    public function test_managing_the_inventory_offers_every_action_on_an_item_in_force(): void
    {
        $item = $this->anItem();

        $list = Livewire::test(ListInventoryItems::class);
        foreach ([...self::CHANGING_ACTIONS, 'history'] as $name) {
            $list->assertTableActionVisible($name, $item);
        }

        $edit = $this->editPage($item);
        foreach ([...self::CHANGING_ACTIONS, 'history'] as $name) {
            $edit->assertActionVisible($name);
        }
    }

    public function test_an_item_with_every_unit_retired_offers_only_its_history(): void
    {
        $item = $this->anItem(['quantity' => 0, 'initial_quantity' => 3]);

        $list = Livewire::test(ListInventoryItems::class)->filterTable('status', 'all');
        foreach (self::CHANGING_ACTIONS as $name) {
            $list->assertTableActionHidden($name, $item);
        }
        $list->assertTableActionVisible('history', $item);

        $edit = $this->editPage($item);
        foreach (self::CHANGING_ACTIONS as $name) {
            $edit->assertActionHidden($name);
        }
        $edit->assertActionVisible('history');
    }

    public function test_seeing_the_inventory_opens_the_history_and_changes_nothing(): void
    {
        $item = $this->anItem();
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        $list = Livewire::test(ListInventoryItems::class)->assertTableActionVisible('history', $item);
        foreach (self::CHANGING_ACTIONS as $name) {
            $list->assertTableActionHidden($name, $item);
        }

        foreach ($this->forgedCalls() as $name => $data) {
            try {
                Livewire::test(ListInventoryItems::class)->callAction(TestAction::make($name)->table($item), data: $data);
            } catch (\Throwable) {
                // Refused either way
            }
        }

        $item->refresh();
        $this->assertSame(4, $item->quantity);
        $this->assertSame($this->location->id, $item->location_id);
        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_retiring_offers_every_unit_today_which_needs_the_confirmation_box(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        Livewire::test(ListInventoryItems::class)
            ->mountAction(TestAction::make('retire')->table($item))
            ->fillForm(['reason' => 'sold'])
            ->callMountedAction()
            ->assertHasFormErrors(['confirmation' => 'accepted'])
            ->assertHasNoFormErrors(['units', 'occurred_on', 'reason']);

        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_retiring_some_units_needs_no_confirmation_box(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($item), data: ['units' => 1, 'reason' => 'broken', 'occurred_on' => '2026-06-14', 'note' => 'Pata rota'])
            ->assertHasNoFormErrors();

        $this->assertSame(3, $item->refresh()->quantity);
        $movement = InventoryMovementModel::query()->sole();
        $this->assertSame('retired', $movement->type);
        $this->assertSame(-1, $movement->quantity_delta);
        $this->assertSame('broken', $movement->retirement_reason);
        $this->assertSame('2026-06-14', $movement->occurred_on->format('Y-m-d'));
        $this->assertSame('Pata rota', $movement->note);
        $this->assertSame($this->manager->id, $movement->actor_id);
    }

    public function test_retiring_every_unit_needs_the_confirmation_box(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($item), data: ['units' => 4, 'reason' => 'sold', 'confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);

        $this->assertSame(4, $item->refresh()->quantity);

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($item), data: ['units' => 4, 'reason' => 'sold', 'confirmation' => true])
            ->assertHasNoFormErrors();

        $this->assertSame(0, $item->refresh()->quantity);
    }

    public function test_retiring_refuses_units_out_of_range_another_reason_without_a_note_and_a_future_date(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($item), data: ['units' => 5, 'reason' => 'lost'])
            ->assertHasFormErrors(['units']);
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($item), data: ['units' => 0, 'reason' => 'lost'])
            ->assertHasFormErrors(['units']);
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($item), data: ['units' => 1, 'reason' => 'other', 'note' => ''])
            ->assertHasFormErrors(['note' => 'required']);
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($item), data: ['units' => 1, 'reason' => 'lost', 'occurred_on' => '2026-06-16'])
            ->assertHasFormErrors(['occurred_on']);

        $this->assertSame(4, $item->refresh()->quantity);
        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_relocating_from_the_edit_page_moves_the_item_and_shows_where_it_is_now(): void
    {
        $item = $this->anItem();

        $this->editPage($item)
            ->callAction('relocate', data: ['location_id' => $this->store->id, 'occurred_on' => '2026-06-15', 'note' => 'Obras'])
            ->assertHasNoFormErrors()
            ->assertSee('Almacén');

        $this->assertSame($this->store->id, $item->refresh()->location_id);
        $movement = InventoryMovementModel::query()->sole();
        $this->assertSame('relocated', $movement->type);
        $this->assertSame('Local', $movement->from_location_name);
        $this->assertSame('Almacén', $movement->to_location_name);
    }

    public function test_relocating_to_where_the_item_already_is_is_refused(): void
    {
        $item = $this->anItem();

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('relocate')->table($item), data: ['location_id' => $this->location->id])
            ->assertHasFormErrors(['location_id']);

        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_adjusting_the_count_records_the_difference_and_needs_a_note(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($item), data: ['quantity' => 6, 'note' => ''])
            ->assertHasFormErrors(['note' => 'required']);
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($item), data: ['quantity' => 4, 'note' => 'Recuento'])
            ->assertHasFormErrors(['quantity']);
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($item), data: ['quantity' => 0, 'note' => 'Recuento'])
            ->assertHasFormErrors(['quantity']);

        $this->assertSame(0, InventoryMovementModel::query()->count());

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($item), data: ['quantity' => 6, 'note' => 'Había dos más'])
            ->assertHasNoFormErrors();

        $this->assertSame(6, $item->refresh()->quantity);
        $this->assertSame(2, InventoryMovementModel::query()->sole()->quantity_delta);
    }

    public function test_a_refusal_the_form_did_not_catch_is_shown_on_a_notice(): void
    {
        $item = $this->anItem(['quantity' => 4]);
        // Someone else retired units while the dialog was open: the service refuses what the form allowed
        $this->mock(ItemServiceInterface::class, static function (MockInterface $service): void {
            $service->shouldReceive('retire')->once()->andThrow(MovementRefusedException::because(MovementRefusal::UnitsOutOfRange));
        });

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($item), data: ['units' => 3, 'reason' => 'lost'])
            ->assertNotified(InventoryItemResource::text('movements.refusals.units_out_of_range'));
    }

    public function test_the_history_tells_each_movement_with_the_names_it_recorded(): void
    {
        $item = $this->anItem(['quantity' => 4, 'unit_value' => '10.00']);
        $deactivated = UserModel::factory()->create(['name' => 'Marta Ejemplo', 'display_name' => 'Marta']);
        $deactivated->delete();
        $gone = UserModel::factory()->create(['name' => 'Anónimo', 'display_name' => null, 'anonymized_at' => now()]);
        $this->movement($item, ['type' => 'acquired', 'quantity_delta' => 4, 'occurred_on' => '2026-01-10', 'actor_id' => $deactivated->id]);
        $this->movement($item, ['type' => 'relocated', 'from_location_name' => 'Local viejo', 'to_location_name' => 'Almacén', 'occurred_on' => '2026-03-01', 'actor_id' => $gone->id]);
        $this->movement($item, ['type' => 'corrected', 'changes' => [
            'category' => ['from' => 'Mobiliario', 'to' => 'Libros'],
            'unit_value' => ['from' => '10.00', 'to' => '1234.50'],
            'acquired_on' => ['from' => null, 'to' => '2025-11-03'],
            'condition' => ['from' => 'good', 'to' => 'worn'],
        ], 'occurred_on' => '2026-04-01', 'actor_id' => $this->manager->id]);
        $this->movement($item, ['type' => 'retired', 'quantity_delta' => -1, 'retirement_reason' => 'broken', 'note' => 'Pata rota', 'occurred_on' => '2026-05-02']);
        $this->movement($item, ['type' => 'count_adjusted', 'quantity_delta' => -2, 'note' => 'Recuento anual', 'occurred_on' => '2026-06-01']);

        $html = $this->history($item);

        foreach ([
            'Alta', '01/06/2026', 'Ajuste de recuento', '−2', 'Recuento anual',
            'Baja', '02/05/2026', 'Rotura', 'Pata rota',
            'Corrección', 'Mobiliario', 'Libros', 'Valor por unidad', '10,00 €', '1.234,50 €', '03/11/2025', 'Deteriorado',
            'Traslado', 'Local viejo', 'Almacén',
            // A deactivated account keeps its public name; an anonymized one shows what the core left
            'Ana', 'Marta', 'Anónimo',
        ] as $text) {
            $this->assertStringContainsString(e($text), $html);
        }
        $this->assertStringNotContainsString('Marta Ejemplo', $html);

        // Newest first
        $this->assertLessThan(strpos($html, '02/05/2026'), strpos($html, '01/06/2026'));
        $this->assertLessThan(strpos($html, '10/01/2026'), strpos($html, '01/03/2026'));
    }

    #[TestWith([null])]
    #[TestWith(['   '])]
    #[TestWith(["\u{A0}"])]
    #[TestWith(["\t\u{A0}\u{3000} "])]
    public function test_the_history_never_shows_an_account_name(?string $none): void
    {
        $item = $this->anItem();
        $nameless = UserModel::factory()->create(['name' => 'Luis Ejemplo', 'display_name' => $none]);
        $this->movement($item, ['type' => 'acquired', 'quantity_delta' => 4, 'occurred_on' => '2026-01-10', 'actor_id' => $nameless->id]);
        $this->movement($item, ['type' => 'count_adjusted', 'quantity_delta' => 1, 'note' => 'Recuento', 'occurred_on' => '2026-02-10']);

        $html = $this->history($item);

        $this->assertStringNotContainsString('Luis Ejemplo', $html);
        $this->assertStringContainsString(e('Anotado por una cuenta sin nombre público'), $html);
        // An account deleted for good, or none at all
        $this->assertStringContainsString(e('Sin autor registrado'), $html);
    }

    public function test_retiring_every_unit_left_after_someone_else_retired_some_needs_the_box_too(): void
    {
        $item = $this->anItem(['quantity' => 4]);
        $page = Livewire::test(ListInventoryItems::class)
            ->mountAction(TestAction::make('retire')->table($item))
            ->fillForm(['units' => 3, 'reason' => 'sold']);

        // Someone else retired one unit while the dialog was open
        $item->update(['quantity' => 3]);

        try {
            $page->callMountedAction();
        } catch (\Throwable) {
            // Refused on the form or on a notice: either way nothing is saved
        }

        $this->assertSame(3, $item->refresh()->quantity);
        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_the_history_reads_in_a_read_only_impersonation_and_nothing_else_runs(): void
    {
        $item = $this->anItem();
        $this->movement($item, ['type' => 'acquired', 'quantity_delta' => 4, 'occurred_on' => '2026-01-10']);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $this->manager, ImpersonationMode::ReadOnly, 'log-id');

        $this->assertStringContainsString('10/01/2026', $this->history($item));
        $this->assertTrue(ReadOnlyActions::allows($this->tableAction('history')));

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($item), data: ['units' => 1, 'reason' => 'lost'])
            ->assertNotified(__('filament.impersonation_read_only.refused', ['name' => 'Ana']));

        $this->assertSame(4, $item->refresh()->quantity);
        $this->assertSame(1, InventoryMovementModel::query()->count());
    }

    public function test_movements_are_never_edited_nor_deleted(): void
    {
        $this->assertSame(['record'], array_map(
            static fn (\ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass(MovementRepositoryInterface::class))->getMethods(),
        ));
        $this->assertNull(Gate::getPolicyFor(InventoryMovementModel::class));

        $modelsWithResource = [];
        foreach (glob(dirname(__DIR__, 3).'/src/Filament/Resources/*Resource.php') ?: [] as $file) {
            /** @var class-string<\Filament\Resources\Resource> $class */
            $class = 'Modules\\Inventory\\Filament\\Resources\\'.basename($file, '.php');
            $modelsWithResource[] = $class::getModel();
        }
        $this->assertNotContains(InventoryMovementModel::class, $modelsWithResource);
        $this->assertSame([], InventoryItemResource::getRelations());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function forgedCalls(): array
    {
        return [
            'retire' => ['units' => 1, 'reason' => 'lost', 'confirmation' => true],
            'relocate' => ['location_id' => $this->store->id],
            'adjustCount' => ['quantity' => 6, 'note' => 'Recuento'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function movement(InventoryItemModel $item, array $attributes): void
    {
        InventoryMovementModel::query()->create(['item_id' => $item->id, ...$attributes]);
    }

    /**
     * The slide-over as the list opens it
     */
    private function history(InventoryItemModel $item): string
    {
        $page = Livewire::test(ListInventoryItems::class)->mountAction(TestAction::make('history')->table($item));
        $instance = $page->instance();
        $this->assertInstanceOf(ListInventoryItems::class, $instance);
        $action = $instance->getMountedAction();
        $this->assertNotNull($action);
        $content = $action->getModalContent();

        return match (true) {
            $content instanceof Htmlable => $content->toHtml(),
            $content instanceof View => $content->render(),
            default => (string) $content,
        };
    }

    private function tableAction(string $name): Action
    {
        $instance = Livewire::test(ListInventoryItems::class)->instance();
        $this->assertInstanceOf(ListInventoryItems::class, $instance);
        $action = $instance->getTable()->getAction($name);
        $this->assertInstanceOf(Action::class, $action);

        return $action;
    }

    /**
     * @return Testable<EditInventoryItem>
     */
    private function editPage(InventoryItemModel $item): Testable
    {
        return Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()]);
    }
}

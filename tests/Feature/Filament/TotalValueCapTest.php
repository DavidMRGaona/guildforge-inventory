<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\DTOs\RetirementDTO;
use Modules\Inventory\Application\Services\ClosingServiceInterface;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Enums\MovementRefusal;
use Modules\Inventory\Domain\Exceptions\ItemValueTooHighException;
use Modules\Inventory\Domain\Exceptions\MovementRefusedException;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ListInventoryClosings;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ViewInventoryClosing;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Filament\Support\ClosingActions;
use Modules\Inventory\Filament\Support\ClosingTexts;
use Modules\Inventory\Filament\Support\ItemTexts;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An item is never worth more than an amount holds (units times unit value, Money::MAX_CENTS):
 * the form and «Ajustar recuento» refuse it on its field, also when only the service sees it,
 * and totals of many items at that value never fail the list, the closing or its page
 */
final class TotalValueCapTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryClosings;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private InventoryCategoryModel $category;

    private InventoryLocationModel $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class, InventoryClosingResource::class]);
        $this->travelTo('2026-06-15 10:00:00');
        $this->category = $this->aCategory();
        $this->location = $this->aLocation();
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE, InventoryPermissions::CLOSE));
    }

    public function test_an_item_is_added_worth_exactly_the_most_an_amount_holds(): void
    {
        $this->create(InventoryItem::MAX_UNITS, Money::largestFitting(InventoryItem::MAX_UNITS)->toDecimal())
            ->assertHasNoFormErrors();

        $item = InventoryItemModel::query()->sole();
        $this->assertSame(InventoryItem::MAX_UNITS, $item->quantity);
        $this->assertSame('99999.99', $item->unit_value);
    }

    public function test_a_unit_value_worth_more_than_an_amount_holds_for_its_units_is_refused_on_its_field(): void
    {
        $page = $this->create(InventoryItem::MAX_UNITS, '100000.00')
            ->assertHasFormErrors(['unit_value']);
        $this->assertFieldError($page, 'unit_value', ItemTexts::unitValueTooHigh(InventoryItem::MAX_UNITS));

        $this->create(2, '9999999999.99')
            ->assertHasFormErrors(['unit_value']);

        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertStringContainsString('99.999,99 €', ItemTexts::unitValueTooHigh(InventoryItem::MAX_UNITS));
        $this->assertStringContainsString('100.000 unidades', ItemTexts::unitValueTooHigh(InventoryItem::MAX_UNITS));
    }

    public function test_more_units_than_an_item_holds_are_refused_whatever_the_value(): void
    {
        $this->create(InventoryItem::MAX_UNITS + 1, null)
            ->assertHasFormErrors(['initial_quantity']);

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_editing_refuses_a_unit_value_worth_too_much_for_the_units_in_force(): void
    {
        $item = $this->anItem(['quantity' => 4, 'initial_quantity' => 4, 'unit_value' => '10.00']);

        $page = Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->fillForm(['unit_value' => '2500000000.00'])
            ->call('save')
            ->assertHasFormErrors(['unit_value']);
        $this->assertFieldError($page, 'unit_value', ItemTexts::unitValueTooHigh(4));

        $this->assertSame('10.00', $item->refresh()->unit_value);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->fillForm(['unit_value' => Money::largestFitting(4)->toDecimal()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(Money::largestFitting(4)->toDecimal(), $item->refresh()->unit_value);
    }

    public function test_a_unit_value_the_service_refuses_is_shown_on_its_field_never_as_an_error_page(): void
    {
        $item = $this->anItem(['quantity' => 4, 'unit_value' => '10.00']);
        // Units adjusted while the form was open: the service, under the item's lock, sees seven
        $this->mock(ItemServiceInterface::class, static function (MockInterface $service): void {
            $service->shouldReceive('update')->once()->andThrow(ItemValueTooHighException::for(7, Money::fromDecimal('2000000000.00')));
            $service->shouldReceive('isInAnyClosing')->andReturn(false);
        });

        $page = Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->fillForm(['unit_value' => '2000000000.00'])
            ->call('save')
            ->assertHasFormErrors(['unit_value']);
        $this->assertFieldError($page, 'unit_value', ItemTexts::unitValueTooHigh(7));
    }

    public function test_the_count_is_adjusted_up_to_what_the_unit_value_lets_the_item_be_worth(): void
    {
        $unitValue = Money::fromCents(intdiv(Money::MAX_CENTS, 50));
        $item = $this->anItem(['quantity' => 3, 'unit_value' => $unitValue->toDecimal()]);

        $page = Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($item), data: ['quantity' => 51, 'note' => 'Recuento'])
            ->assertHasFormErrors(['quantity']);
        $this->assertFieldError($page, 'quantity', ItemTexts::quantityTooHigh($unitValue));

        $this->assertSame(3, $item->refresh()->quantity);
        $this->assertSame(0, InventoryMovementModel::query()->count());

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($item), data: ['quantity' => 50, 'note' => 'Recuento'])
            ->assertHasNoFormErrors();

        $this->assertSame(50, $item->refresh()->quantity);
        $this->assertStringContainsString('50 unidades', ItemTexts::quantityTooHigh($unitValue));
    }

    public function test_a_count_the_service_refuses_for_its_value_is_shown_on_its_field(): void
    {
        $item = $this->anItem(['quantity' => 3, 'unit_value' => '10.00']);
        // The unit value was raised while the dialog was open: only the service sees it
        $this->mock(ItemServiceInterface::class, static function (MockInterface $service): void {
            $service->shouldReceive('adjustCount')->once()->andThrow(ItemValueTooHighException::for(6, Money::fromDecimal('5000000000.00')));
        });

        $page = Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($item), data: ['quantity' => 6, 'note' => 'Recuento'])
            ->assertHasFormErrors(['quantity']);
        $this->assertFieldError($page, 'quantity', ItemTexts::quantityTooHigh(Money::fromDecimal('5000000000.00')));
    }

    public function test_more_units_than_an_item_holds_are_refused_by_the_service_with_a_notice(): void
    {
        $item = $this->anItem(['quantity' => 3]);
        $this->mock(ItemServiceInterface::class, static function (MockInterface $service): void {
            $service->shouldReceive('adjustCount')->once()->andThrow(MovementRefusedException::because(MovementRefusal::CountTooHigh));
        });

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($item), data: ['quantity' => 6, 'note' => 'Recuento'])
            ->assertNotified('Un bien tiene como mucho 100.000 unidades.');
    }

    public function test_the_list_adds_many_items_at_the_largest_value_exactly(): void
    {
        $this->manyItems(1000, ['category_id' => $this->category->id, 'location_id' => $this->location->id, 'quantity' => 1, 'unit_value' => '9999999999.99']);

        Livewire::test(ListInventoryItems::class)
            ->assertOk()
            ->assertSee('1000 bienes · 1000 unidades · Valor: 9.999.999.999.990,00 €', escape: false);
    }

    public function test_the_list_tells_a_total_out_of_range_never_an_error_page(): void
    {
        // Rows written around the module, worth together more than an integer of cents holds
        $this->manyItems(2, ['quantity' => 9_000_000, 'unit_value' => '9999999999.99']);

        Livewire::test(ListInventoryItems::class)
            ->assertOk()
            ->assertSee('Valor: '.ItemTexts::outOfRange());
    }

    public function test_a_total_out_of_range_is_told_in_the_preview_and_refuses_the_closing_with_a_notice(): void
    {
        $this->manyItems(2, ['quantity' => 9_000_000, 'unit_value' => '9999999999.99']);

        $page = Livewire::test(ListInventoryClosings::class)
            ->mountAction(ClosingActions::CLOSE)
            ->setActionData(['label' => 'Ejercicio 2025', 'closed_on' => '2025-12-31']);
        $html = $this->dialogHtml($page);

        $this->assertStringContainsString('Valor: '.ItemTexts::outOfRange(), $html);
        $this->assertStringContainsString(ClosingTexts::refusal(ClosingRefusal::TotalOutOfRange), $html);

        Livewire::test(ListInventoryClosings::class)
            ->callAction(ClosingActions::CLOSE, data: ['label' => 'Ejercicio 2025', 'closed_on' => '2025-12-31'])
            ->assertNotified(ClosingTexts::refusal(ClosingRefusal::TotalOutOfRange));

        $this->assertSame(0, InventoryClosingModel::query()->count());
    }

    public function test_a_closing_copies_an_item_worth_more_then_than_an_item_may_be_now_and_adds_it_up_exactly(): void
    {
        $items = app(ItemServiceInterface::class);
        // Ten chairs at 100 € in 2025; nine sold in 2026, and the one left valued at the most an item may be
        $item = $items->create($this->newItem($this->category->id, $this->location->id, 10, ['unitValue' => '100.00', 'acquiredOn' => '2025-03-01']), null);
        $items->retire($item->id, new RetirementDTO(9, 'sold', '2026-02-01', null), null);
        $items->update($item->id, $this->details($this->category->id, ['unitValue' => '9999999999.99', 'acquiredOn' => '2025-03-01']), null);

        $preview = app(ClosingServiceInterface::class)->preview('2025-12-31');
        $closing = app(ClosingServiceInterface::class)->close('Ejercicio 2025', '2025-12-31', null);

        // The copy holds the ten units of then at today's unit value: past what an item may be worth
        $this->assertSame(10 * Money::MAX_CENTS, $preview->value?->cents);
        $this->assertSame(10 * Money::MAX_CENTS, $closing->totalValue->cents);
        $this->assertSame(10 * Money::MAX_CENTS, InventoryClosingItemModel::query()->sole()->total_value_cents);

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->id])
            ->assertOk()
            ->assertSee('99.999.999.999,90 €');
    }

    public function test_the_closing_page_adds_up_huge_copies_without_failing(): void
    {
        $closing = $this->anApprovedClosing('2025-12-31', [
            'items_count' => 3,
            'units_count' => 3_000_000_000,
            'total_value_cents' => 3 * Money::MAX_CENTS,
            'unvalued_count' => 0,
        ]);
        // A copy written around the module: one category adds up past what an integer holds
        foreach ([['Mobiliario', PHP_INT_MAX - 10], ['Mobiliario', 20], ['Juegos', Money::MAX_CENTS]] as $i => [$category, $cents]) {
            InventoryClosingItemModel::query()->create([
                'closing_id' => $closing->id,
                'name' => 'Bien '.$i,
                'category_name' => $category,
                'location_name' => 'Local',
                'quantity' => 1_000_000_000,
                'condition' => 'good',
                'acquisition_type' => 'purchase',
                'unit_value' => '1.00',
                'total_value_cents' => $cents,
            ]);
        }

        Livewire::test(ViewInventoryClosing::class, ['record' => $closing->getKey()])
            ->assertOk()
            ->assertSee('29.999.999.999,97 €')
            ->assertSee('9.999.999.999,99 €')
            ->assertSee('Valor: '.ItemTexts::outOfRange());
    }

    /**
     * @param  Testable<ListInventoryClosings>  $page
     */
    private function dialogHtml(Testable $page): string
    {
        // Filament draws action modals outside the component's HTML: render the dialog itself
        return $page->instance()->getSchema('mountedActionSchema0')?->toHtml() ?? '';
    }

    /**
     * The field's message, read from the errors: the assertions take a message with a colon for
     * a rule with parameters
     *
     * @param  Testable<covariant \Livewire\Component>  $page
     */
    private function assertFieldError(Testable $page, string $field, string $message): void
    {
        $messages = [];

        foreach ($page->errors()->messages() as $key => $fieldMessages) {
            if ($key === 'data.'.$field || str_ends_with($key, '.data.'.$field)) {
                array_push($messages, ...$fieldMessages);
            }
        }

        $this->assertContains($message, $messages);
    }

    /**
     * @return Testable<CreateInventoryItem>
     */
    private function create(int $units, ?string $unitValue): Testable
    {
        return Livewire::test(CreateInventoryItem::class)
            ->fillForm([
                'name' => 'Proyector',
                'category_id' => $this->category->id,
                'location_id' => $this->location->id,
                'initial_quantity' => $units,
                'unit_value' => $unitValue,
            ])
            ->call('create');
    }
}

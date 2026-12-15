<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use InvalidArgumentException;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\Enums\MovementRefusal;
use Modules\Inventory\Domain\Exceptions\ItemValueTooHighException;
use Modules\Inventory\Domain\Exceptions\MovementRefusedException;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Domain\ValueObjects\Money;
use PHPUnit\Framework\TestCase;

/**
 * What an item may hold, whoever writes it: up to MAX_UNITS units, and its units in force times
 * its unit value never past Money::MAX_CENTS, so any inventory's total fits in an integer
 */
final class InventoryItemCapsTest extends TestCase
{
    public function test_an_item_is_acquired_with_at_most_the_largest_number_of_units(): void
    {
        $item = InventoryItem::acquire('id', $this->details(), 'location', InventoryItem::MAX_UNITS, null);

        $this->assertSame(InventoryItem::MAX_UNITS, $item->quantity);

        $this->expectException(InvalidArgumentException::class);

        InventoryItem::acquire('id', $this->details(), 'location', InventoryItem::MAX_UNITS + 1, null);
    }

    public function test_a_stored_item_is_read_as_it_is_whatever_the_rule_says(): void
    {
        // Rows written around the module are read, so they can still be retired, moved, corrected or deleted
        $item = InventoryItem::restore('id', $this->details(Money::fromCents(Money::MAX_CENTS)), 'location', InventoryItem::MAX_UNITS + 1, InventoryItem::MAX_UNITS + 5, null);

        $this->assertSame(InventoryItem::MAX_UNITS + 1, $item->quantity);
        $this->assertSame(InventoryItem::MAX_UNITS + 5, $item->initialQuantity);
    }

    public function test_a_stored_item_still_needs_the_minimums(): void
    {
        try {
            InventoryItem::restore('id', $this->details(), 'location', -1, 1, null);
            $this->fail('An item was restored with negative units');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);

        InventoryItem::restore('id', $this->details(), 'location', 0, 0, null);
    }

    public function test_an_item_is_acquired_worth_at_most_the_largest_amount(): void
    {
        $largest = Money::largestFitting(InventoryItem::MAX_UNITS);
        $item = InventoryItem::acquire('id', $this->details($largest), 'location', InventoryItem::MAX_UNITS, null);

        $this->assertSame($largest->cents * InventoryItem::MAX_UNITS, $item->totalValue()?->cents);

        try {
            InventoryItem::acquire('id', $this->details(Money::fromCents($largest->cents + 1)), 'location', InventoryItem::MAX_UNITS, null);
            $this->fail('An item was acquired worth more than an amount holds');
        } catch (ItemValueTooHighException $refused) {
            $this->assertSame(InventoryItem::MAX_UNITS, $refused->quantity);
            $this->assertSame($largest->cents + 1, $refused->unitValue->cents);
        }
    }

    public function test_one_unit_may_be_worth_the_largest_amount(): void
    {
        $item = InventoryItem::acquire('id', $this->details(Money::fromCents(Money::MAX_CENTS)), 'location', 1, null);

        $this->assertSame(Money::MAX_CENTS, $item->totalValue()?->cents);

        $this->expectException(ItemValueTooHighException::class);

        InventoryItem::acquire('id', $this->details(Money::fromCents(Money::MAX_CENTS)), 'location', 2, null);
    }

    public function test_an_item_stored_past_the_rule_is_retired_and_moved_as_any_other(): void
    {
        $item = $this->pastTheRule();

        $item->retire(1, false);
        $item->relocate('another');

        $this->assertSame(3, $item->quantity);
        $this->assertSame('another', $item->locationId);
    }

    public function test_an_item_stored_past_the_rule_is_put_right_by_lowering_its_value_or_its_count(): void
    {
        $item = $this->pastTheRule();
        $item->revise($this->details(Money::largestFitting(4)));
        $this->assertSame(Money::largestFitting(4)->cents, $item->details->unitValue?->cents);

        $item = $this->pastTheRule();
        $item->adjustCount(1);
        $this->assertSame(1, $item->quantity);
    }

    public function test_a_change_that_leaves_an_item_past_the_rule_is_refused(): void
    {
        $item = $this->pastTheRule();

        try {
            $item->revise($this->details(Money::fromCents(Money::MAX_CENTS - 1)));
            $this->fail('A correction left the item worth more than an amount holds');
        } catch (ItemValueTooHighException $refused) {
            $this->assertSame(4, $refused->quantity);
        }

        $this->expectException(ItemValueTooHighException::class);

        $item->adjustCount(3);
    }

    public function test_a_retired_item_may_keep_any_unit_value(): void
    {
        $item = InventoryItem::restore('id', $this->details(Money::fromCents(Money::MAX_CENTS)), 'location', 0, 5, null);

        $this->assertSame(0, $item->totalValue()?->cents);
    }

    public function test_a_new_unit_value_is_refused_past_the_largest_amount_for_the_units_in_force(): void
    {
        $item = InventoryItem::acquire('id', $this->details(), 'location', 4, null);
        $largest = Money::largestFitting(4);

        $item->revise($this->details($largest));
        $this->assertSame($largest->cents, $item->details->unitValue?->cents);

        try {
            $item->revise($this->details(Money::fromCents($largest->cents + 1)));
            $this->fail('A unit value was accepted past the largest amount');
        } catch (ItemValueTooHighException $refused) {
            $this->assertSame(4, $refused->quantity);
        }

        // Refused, so nothing changed
        $this->assertSame($largest->cents, $item->details->unitValue->cents);
    }

    public function test_the_count_is_adjusted_up_to_the_largest_number_of_units(): void
    {
        $item = InventoryItem::acquire('id', $this->details(), 'location', 3, null);

        $this->assertSame(InventoryItem::MAX_UNITS - 3, $item->adjustCount(InventoryItem::MAX_UNITS));

        $item = InventoryItem::acquire('id', $this->details(), 'location', 3, null);

        try {
            $item->adjustCount(InventoryItem::MAX_UNITS + 1);
            $this->fail('The count was adjusted past the largest number of units');
        } catch (MovementRefusedException $refused) {
            $this->assertSame(MovementRefusal::CountTooHigh, $refused->reason);
        }

        $this->assertSame(3, $item->quantity);
    }

    public function test_the_count_is_adjusted_up_to_what_the_unit_value_lets_it_be_worth(): void
    {
        $unitValue = Money::fromCents(intdiv(Money::MAX_CENTS, 50));
        $item = InventoryItem::acquire('id', $this->details($unitValue), 'location', 3, null);

        $item->adjustCount(50);
        $this->assertSame(50, $item->quantity);

        try {
            $item->adjustCount(51);
            $this->fail('The count was adjusted past what the unit value lets it be worth');
        } catch (ItemValueTooHighException $refused) {
            $this->assertSame(51, $refused->quantity);
            $this->assertSame($unitValue->cents, $refused->unitValue->cents);
        }

        $this->assertSame(50, $item->quantity);
    }

    public function test_the_largest_number_of_units_an_item_may_hold_follows_its_unit_value(): void
    {
        $this->assertSame(InventoryItem::MAX_UNITS, InventoryItem::maxUnitsFor(null));
        $this->assertSame(InventoryItem::MAX_UNITS, InventoryItem::maxUnitsFor(Money::fromCents(1)));
        $this->assertSame(InventoryItem::MAX_UNITS, InventoryItem::maxUnitsFor(Money::zero()));
        $this->assertSame(50, InventoryItem::maxUnitsFor(Money::fromCents(intdiv(Money::MAX_CENTS, 50))));
        $this->assertSame(1, InventoryItem::maxUnitsFor(Money::fromCents(Money::MAX_CENTS)));
    }

    /**
     * Four units at the largest unit value: written around the module, past the rule
     */
    private function pastTheRule(): InventoryItem
    {
        return InventoryItem::restore('id', $this->details(Money::fromCents(Money::MAX_CENTS)), 'location', 4, 4, null);
    }

    private function details(?Money $unitValue = null): ItemDetails
    {
        return new ItemDetails(
            name: 'Sillas',
            description: null,
            categoryId: 'category',
            condition: ItemCondition::Good,
            acquisitionType: AcquisitionType::Purchase,
            acquiredOn: null,
            unitValue: $unitValue,
            voucherReference: null,
            bookValue: null,
            encumbrances: null,
            notes: null,
            imagePublicId: null,
        );
    }
}

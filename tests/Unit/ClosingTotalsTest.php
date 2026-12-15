<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use DateTimeImmutable;
use Modules\Inventory\Domain\Entities\Closing;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Exceptions\ClosingRefusedException;
use Modules\Inventory\Domain\ValueObjects\ClosedItem;
use Modules\Inventory\Domain\ValueObjects\ClosingTotals;
use Modules\Inventory\Domain\ValueObjects\Money;
use PHPUnit\Framework\TestCase;

/**
 * What a closing adds up to, in whole cents that never become a float: a total past what an
 * integer holds is out of range, and the closing is refused rather than stored wrong
 */
final class ClosingTotalsTest extends TestCase
{
    public function test_it_adds_the_units_and_the_valued_items_and_counts_the_others_apart(): void
    {
        $totals = ClosingTotals::of([
            $this->item(3, Money::fromDecimal('12.50')),
            $this->item(2, null),
            $this->item(1, Money::fromDecimal('0.07')),
        ]);

        $this->assertSame(3, $totals->items);
        $this->assertSame(6, $totals->units);
        $this->assertSame(3757, $totals->value->cents);
        $this->assertSame(1, $totals->unvalued);
    }

    public function test_items_at_the_largest_amount_add_up_exactly(): void
    {
        $items = array_fill(0, 1000, $this->item(1, Money::fromCents(Money::MAX_CENTS)));

        $this->assertSame(1000 * Money::MAX_CENTS, ClosingTotals::of($items)->value->cents);
    }

    public function test_a_total_past_what_an_integer_holds_is_out_of_range(): void
    {
        $unit = Money::fromCents(intdiv(PHP_INT_MAX, 2) + 1);
        $totals = ClosingTotals::of([$this->item(1, $unit), $this->item(1, $unit)]);

        $this->assertFalse($totals->value->isKnown());
        $this->assertSame(2, $totals->units);
    }

    public function test_a_row_past_what_an_integer_holds_is_out_of_range_never_a_float(): void
    {
        $totals = ClosingTotals::of([$this->item(3, Money::fromCents(intdiv(PHP_INT_MAX, 2)))]);

        $this->assertFalse($totals->value->isKnown());
    }

    public function test_a_closing_is_refused_when_its_total_is_out_of_range(): void
    {
        $unit = Money::fromCents(intdiv(PHP_INT_MAX, 2) + 1);

        try {
            Closing::close('id', 'Cierre 2026', new DateTimeImmutable('2026-12-31'), null, [$this->item(1, $unit), $this->item(1, $unit)]);
            $this->fail('A closing was made with a total past what an integer holds');
        } catch (ClosingRefusedException $refused) {
            $this->assertSame(ClosingRefusal::TotalOutOfRange, $refused->reason);
        }
    }

    public function test_a_closing_keeps_the_totals_it_adds_up(): void
    {
        $closing = Closing::close('id', 'Cierre 2026', new DateTimeImmutable('2026-12-31'), null, [
            $this->item(2, Money::fromCents(Money::MAX_CENTS)),
            $this->item(4, null),
        ]);

        $this->assertSame(2, $closing->itemsCount);
        $this->assertSame(6, $closing->unitsCount);
        $this->assertSame(2 * Money::MAX_CENTS, $closing->totalValue->cents);
        $this->assertSame(1, $closing->unvaluedCount);
    }

    private function item(int $quantity, ?Money $unitValue): ClosedItem
    {
        return new ClosedItem(
            itemId: null,
            name: 'Sillas',
            description: null,
            categoryName: 'Mobiliario',
            locationName: 'Local',
            quantity: $quantity,
            condition: 'good',
            acquisitionType: 'purchase',
            acquiredOn: null,
            unitValue: $unitValue,
            voucherReference: null,
            bookValue: null,
            encumbrances: null,
        );
    }
}

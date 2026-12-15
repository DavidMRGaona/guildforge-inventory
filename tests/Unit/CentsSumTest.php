<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use Modules\Inventory\Domain\ValueObjects\CentsSum;
use PHPUnit\Framework\TestCase;

/**
 * Totals in whole cents that never become a float nor throw: past what an integer holds the
 * total is out of range, and stays so
 */
final class CentsSumTest extends TestCase
{
    public function test_it_adds_whole_cents(): void
    {
        $sum = CentsSum::zero()->plus(1250)->plus(7)->plus(0);

        $this->assertTrue($sum->isKnown());
        $this->assertSame(1257, $sum->cents);
        $this->assertSame(1257, $sum->money()?->cents);
    }

    public function test_a_unit_value_times_its_units(): void
    {
        $this->assertSame(3750, CentsSum::product(1250, 3)->cents);
        $this->assertSame(0, CentsSum::product(1250, 0)->cents);
        $this->assertSame(0, CentsSum::product(0, 7)->cents);
    }

    public function test_past_the_largest_integer_the_sum_is_out_of_range_and_stays_so(): void
    {
        $sum = CentsSum::zero()->plus(PHP_INT_MAX)->plus(1);

        $this->assertFalse($sum->isKnown());
        $this->assertNull($sum->cents);
        $this->assertNull($sum->money());
        $this->assertFalse($sum->plus(0)->isKnown());
        $this->assertFalse(CentsSum::zero()->plusSum($sum)->isKnown());
    }

    public function test_the_largest_integer_itself_is_still_known(): void
    {
        $this->assertSame(PHP_INT_MAX, CentsSum::zero()->plus(PHP_INT_MAX - 1)->plus(1)->cents);
        $this->assertSame(PHP_INT_MAX, CentsSum::product(PHP_INT_MAX, 1)->cents);
    }

    public function test_a_product_past_the_largest_integer_is_out_of_range(): void
    {
        // The most an item may hold: a decimal(12,2) unit value times an unsigned integer of units
        $this->assertFalse(CentsSum::product(999_999_999_999, 4_294_967_295)->isKnown());
        $this->assertFalse(CentsSum::product(intdiv(PHP_INT_MAX, 2) + 1, 2)->isKnown());
    }

    public function test_sums_add_up(): void
    {
        $this->assertSame(30, CentsSum::zero()->plus(10)->plusSum(CentsSum::zero()->plus(20))->cents);
        $this->assertFalse(CentsSum::zero()->plus(PHP_INT_MAX)->plusSum(CentsSum::zero()->plus(1))->isKnown());
    }
}

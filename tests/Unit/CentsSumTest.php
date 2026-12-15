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
        // The most an item may hold: a decimal(12,2) unit value times an integer column of units
        $this->assertFalse(CentsSum::product(999_999_999_999, 2_147_483_647)->isKnown());
        $this->assertFalse(CentsSum::product(intdiv(PHP_INT_MAX, 2) + 1, 2)->isKnown());
    }

    public function test_sums_add_up(): void
    {
        $this->assertSame(30, CentsSum::zero()->plus(10)->plusSum(CentsSum::zero()->plus(20))->cents);
        $this->assertFalse(CentsSum::zero()->plus(PHP_INT_MAX)->plusSum(CentsSum::zero()->plus(1))->isKnown());
    }

    public function test_a_sum_read_from_the_database_is_kept_exactly(): void
    {
        $this->assertSame(0, CentsSum::fromDatabase(0)->cents);
        $this->assertSame(1257, CentsSum::fromDatabase(1257)->cents);
        // PostgreSQL answers sums of bigints as numeric, read as text
        $this->assertSame(1257, CentsSum::fromDatabase('1257')->cents);
        $this->assertSame(PHP_INT_MAX, CentsSum::fromDatabase((string) PHP_INT_MAX)->cents);
        $this->assertSame(5, CentsSum::fromDatabase('0005')->cents);
        // A numeric with a scale, as another expression might answer it, is still whole cents
        $this->assertSame(1257, CentsSum::fromDatabase('1257.00')->cents);
        $this->assertSame(1257, CentsSum::fromDatabase('1257.0')->cents);
        $this->assertSame(PHP_INT_MAX, CentsSum::fromDatabase(PHP_INT_MAX.'.000')->cents);
    }

    public function test_a_sum_from_the_database_past_what_an_integer_holds_is_out_of_range_never_cut(): void
    {
        $this->assertFalse(CentsSum::fromDatabase('9223372036854775808')->isKnown());
        $this->assertFalse(CentsSum::fromDatabase('18000000000000000000')->isKnown());
    }

    public function test_a_sum_from_the_database_that_is_not_whole_cents_is_out_of_range(): void
    {
        $this->assertFalse(CentsSum::fromDatabase(1.8e19)->isKnown());
        $this->assertFalse(CentsSum::fromDatabase('12.5')->isKnown());
        $this->assertFalse(CentsSum::fromDatabase('12.')->isKnown());
        $this->assertFalse(CentsSum::fromDatabase('9223372036854775808.00')->isKnown());
        $this->assertFalse(CentsSum::fromDatabase('-3')->isKnown());
        $this->assertFalse(CentsSum::fromDatabase(-3)->isKnown());
        $this->assertFalse(CentsSum::fromDatabase(null)->isKnown());
    }
}

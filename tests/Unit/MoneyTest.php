<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use InvalidArgumentException;
use Modules\Inventory\Domain\Exceptions\AmountOutOfRangeException;
use Modules\Inventory\Domain\ValueObjects\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Euros in whole cents: read and written as the decimal columns hold them, never through floats
 */
final class MoneyTest extends TestCase
{
    /**
     * @return array<string, array{string, int, string}>
     */
    public static function amounts(): array
    {
        return [
            'whole' => ['12', 1200, '12.00'],
            'one decimal' => ['12.5', 1250, '12.50'],
            'two decimals' => ['0.07', 7, '0.07'],
            'zero' => ['0', 0, '0.00'],
            'largest' => ['9999999999.99', 999_999_999_999, '9999999999.99'],
            'with spaces' => [' 3.10 ', 310, '3.10'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_a_decimal_amount_is_kept_in_cents(string $typed, int $cents, string $stored): void
    {
        $money = Money::fromDecimal($typed);

        $this->assertSame($cents, $money->cents);
        $this->assertSame($stored, $money->toDecimal());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformed(): array
    {
        return [
            'negative' => ['-1'],
            'three decimals' => ['1.005'],
            'comma' => ['1,50'],
            'too large' => ['10000000000'],
            'text' => ['doce'],
            'empty' => [''],
            'exponent' => ['1e3'],
        ];
    }

    #[DataProvider('malformed')]
    public function test_anything_else_is_refused(string $typed): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromDecimal($typed);
    }

    public function test_a_negative_amount_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromCents(-1);
    }

    public function test_units_and_sums_add_up_exactly(): void
    {
        // 0.1 + 0.2 in floats is not 0.3
        $sum = Money::fromDecimal('0.1')->plus(Money::fromDecimal('0.2'));

        $this->assertTrue($sum->equals(Money::fromDecimal('0.3')));
        $this->assertSame('36.90', Money::fromDecimal('12.30')->times(3)->toDecimal());
    }

    public function test_it_is_written_for_people_with_the_separators_given(): void
    {
        $this->assertSame('1.234.567,05', Money::fromDecimal('1234567.05')->format(',', '.'));
        $this->assertSame('0,50', Money::fromDecimal('0.5')->format(',', '.'));
        $this->assertSame('1,234.00', Money::fromDecimal('1234')->format('.', ','));
    }

    public function test_a_product_up_to_what_an_integer_holds_is_exact(): void
    {
        $unit = Money::fromCents(intdiv(PHP_INT_MAX, 7));

        $this->assertSame(intdiv(PHP_INT_MAX, 7) * 7, $unit->times(7)->cents);
        $this->assertSame(0, Money::fromCents(PHP_INT_MAX)->times(0)->cents);
    }

    public function test_a_product_past_what_an_integer_holds_is_refused_never_a_float(): void
    {
        $this->expectException(AmountOutOfRangeException::class);

        Money::fromCents(intdiv(PHP_INT_MAX, 7) + 1)->times(7);
    }

    public function test_a_negative_quantity_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromCents(100)->times(-1);
    }

    public function test_a_sum_up_to_what_an_integer_holds_is_exact(): void
    {
        $this->assertSame(PHP_INT_MAX, Money::fromCents(PHP_INT_MAX - 5)->plus(Money::fromCents(5))->cents);
    }

    public function test_a_sum_past_what_an_integer_holds_is_refused_never_a_float(): void
    {
        $this->expectException(AmountOutOfRangeException::class);

        Money::fromCents(PHP_INT_MAX - 5)->plus(Money::fromCents(6));
    }

    public function test_it_fits_times_a_quantity_while_the_product_stays_within_an_amount(): void
    {
        $unit = Money::fromCents(intdiv(Money::MAX_CENTS, 100_000));

        $this->assertTrue($unit->fitsTimes(100_000));
        $this->assertFalse(Money::fromCents($unit->cents + 1)->fitsTimes(100_000));
        $this->assertTrue(Money::fromCents(Money::MAX_CENTS)->fitsTimes(1));
        $this->assertFalse(Money::fromCents(Money::MAX_CENTS)->fitsTimes(2));
        $this->assertTrue(Money::fromCents(PHP_INT_MAX)->fitsTimes(0));
        $this->assertFalse(Money::fromCents(1)->fitsTimes(-1));
    }

    public function test_the_largest_unit_value_for_a_quantity_still_fits(): void
    {
        $largest = Money::largestFitting(3);

        $this->assertSame(intdiv(Money::MAX_CENTS, 3), $largest->cents);
        $this->assertTrue($largest->fitsTimes(3));
        $this->assertFalse(Money::fromCents($largest->cents + 1)->fitsTimes(3));
    }
}

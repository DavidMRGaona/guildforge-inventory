<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use InvalidArgumentException;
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
}

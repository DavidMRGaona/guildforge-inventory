<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\ValueObjects;

use InvalidArgumentException;
use Modules\Inventory\Domain\Exceptions\AmountOutOfRangeException;

/**
 * An amount of euros, kept in whole cents so no sum ever drifts as floats do. Read and written
 * as a decimal string with a point and two decimals ("1234.50"), as the `decimal(12,2)`
 * columns hold it. Products and sums are checked before they are worked out, so they never
 * turn into a float: past what an integer holds they are refused.
 */
final readonly class Money
{
    /** What a `decimal(12,2)` column holds: ten digits before the point */
    public const int MAX_CENTS = 999_999_999_999;

    /** How an amount is written: digits, and a point with one or two more; nothing else */
    private const string DECIMAL_PATTERN = '/^(\d{1,10})(?:\.(\d{1,2}))?$/D';

    private function __construct(public int $cents) {}

    /**
     * @throws InvalidArgumentException when negative
     */
    public static function fromCents(int $cents): self
    {
        if ($cents < 0) {
            throw new InvalidArgumentException('An amount cannot be negative');
        }

        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * "12", "12.5" or "12.50"; at most ten digits before the point and two after it
     *
     * @throws InvalidArgumentException when it is not such a number
     */
    public static function fromDecimal(string $amount): self
    {
        if (preg_match(self::DECIMAL_PATTERN, trim($amount), $parts) !== 1) {
            throw new InvalidArgumentException('An amount is a number of euros with at most two decimals');
        }

        return new self((int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '0', 2, '0'));
    }

    /**
     * Whether fromDecimal() takes it: what the panel's fields check, so both refuse the same
     */
    public static function isDecimal(string $amount): bool
    {
        return preg_match(self::DECIMAL_PATTERN, trim($amount)) === 1;
    }

    /**
     * As the column stores it: "1234.50"
     */
    public function toDecimal(): string
    {
        return sprintf('%d.%02d', intdiv($this->cents, 100), $this->cents % 100);
    }

    /**
     * For people: "1.234,50" with the separators of the language shown
     */
    public function format(string $decimalSeparator, string $thousandsSeparator): string
    {
        return number_format(intdiv($this->cents, 100), 0, '', $thousandsSeparator)
            .$decimalSeparator
            .sprintf('%02d', $this->cents % 100);
    }

    /**
     * The largest amount that still fits in one (MAX_CENTS) once multiplied by the quantity: the
     * most a unit may be worth when there are that many
     *
     * @throws InvalidArgumentException when the quantity is below one
     */
    public static function largestFitting(int $quantity): self
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('A unit value fits a quantity of one at least');
        }

        return new self(intdiv(self::MAX_CENTS, $quantity));
    }

    /**
     * Whether this amount times the quantity still fits in one (MAX_CENTS): the rule an item's
     * value follows wherever it is written. Compared by division, so the product is never
     * worked out.
     */
    public function fitsTimes(int $quantity): bool
    {
        return $quantity === 0 || ($quantity > 0 && $this->cents <= intdiv(self::MAX_CENTS, $quantity));
    }

    /**
     * The amount times a quantity, up to what an integer holds. It never applies an item's cap
     * (Money::MAX_CENTS): a closing's copy may be worth more than an item may be now. The cap is
     * fitsTimes().
     *
     * @throws InvalidArgumentException when the quantity is negative
     * @throws AmountOutOfRangeException when the product is past what an integer holds
     */
    public function times(int $quantity): self
    {
        if ($quantity < 0) {
            throw new InvalidArgumentException('An amount is multiplied by a quantity that is not negative');
        }

        if ($quantity !== 0 && $this->cents > intdiv(PHP_INT_MAX, $quantity)) {
            throw AmountOutOfRangeException::product();
        }

        return new self($this->cents * $quantity);
    }

    /**
     * @throws AmountOutOfRangeException when the sum is past what an integer holds
     */
    public function plus(self $other): self
    {
        if ($other->cents > PHP_INT_MAX - $this->cents) {
            throw AmountOutOfRangeException::sum();
        }

        return new self($this->cents + $other->cents);
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }
}

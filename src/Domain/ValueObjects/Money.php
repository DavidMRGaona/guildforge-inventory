<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * An amount of euros, kept in whole cents so no sum ever drifts as floats do. Read and written
 * as a decimal string with a point and two decimals ("1234.50"), as the `decimal(12,2)`
 * columns hold it.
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

    public function times(int $quantity): self
    {
        return self::fromCents($this->cents * $quantity);
    }

    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }
}

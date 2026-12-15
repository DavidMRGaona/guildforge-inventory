<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\ValueObjects;

/**
 * A total in whole cents that never turns into a float nor throws: past what an integer holds it
 * is out of range (`cents` null) and stays so, whatever is added after. Every total of many
 * items adds up through it (the list, closings, exports and printouts). An item is worth at most
 * Money::MAX_CENTS, so a total only goes out of range past about nine million items at that
 * value, or with data written around the module; either way it is told, never cut.
 */
final readonly class CentsSum
{
    private function __construct(public ?int $cents) {}

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * A sum the database worked out: an integer, or the text PostgreSQL answers for a sum of
     * bigints (numeric). Read digit by digit, so a sum past what an integer holds is out of
     * range rather than cut to PHP_INT_MAX as a cast would. Zeros after a point are taken (a
     * numeric with a scale); anything else that is not whole cents (a float, a fraction, a sign)
     * is out of range too.
     */
    public static function fromDatabase(mixed $value): self
    {
        if (is_int($value)) {
            return new self($value >= 0 ? $value : null);
        }

        // Whole cents only: a numeric answered with a scale ("123.00") is still whole
        if (! is_string($value) || preg_match('/^(\d+)(?:\.0+)?$/D', $value, $parts) !== 1) {
            return new self(null);
        }

        $digits = ltrim($parts[1], '0');
        $max = (string) PHP_INT_MAX;

        if ($digits === '') {
            return new self(0);
        }

        // Same length: compared as text, digit by digit
        if (strlen($digits) > strlen($max) || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            return new self(null);
        }

        return new self((int) $digits);
    }

    /**
     * A unit value times its units
     */
    public static function product(int $cents, int $quantity): self
    {
        if ($cents < 0 || $quantity < 0) {
            return new self(null);
        }

        if ($quantity !== 0 && $cents > intdiv(PHP_INT_MAX, $quantity)) {
            return new self(null);
        }

        return new self($cents * $quantity);
    }

    public function plus(int $cents): self
    {
        if ($this->cents === null || $cents < 0 || $cents > PHP_INT_MAX - $this->cents) {
            return new self(null);
        }

        return new self($this->cents + $cents);
    }

    public function plusSum(self $other): self
    {
        return $other->cents === null ? new self(null) : $this->plus($other->cents);
    }

    public function isKnown(): bool
    {
        return $this->cents !== null;
    }

    /**
     * The total as an amount, null when out of range
     */
    public function money(): ?Money
    {
        return $this->cents === null ? null : Money::fromCents($this->cents);
    }
}

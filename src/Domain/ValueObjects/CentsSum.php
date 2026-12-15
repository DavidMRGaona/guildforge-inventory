<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\ValueObjects;

/**
 * A total in whole cents that never turns into a float nor throws: past what an integer holds it
 * is out of range (`cents` null) and stays so, whatever is added after. Subtotals and totals of
 * exports and printouts add up through it, so data no field would accept today (amounts are not
 * capped yet) can never break them.
 */
final readonly class CentsSum
{
    private function __construct(public ?int $cents) {}

    public static function zero(): self
    {
        return new self(0);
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

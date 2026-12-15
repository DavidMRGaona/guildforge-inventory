<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;
use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * An item's units in force times its unit value would be worth more than an amount holds
 * (Money::MAX_CENTS). Says both, so the panel can tell the largest unit value for those units or
 * the largest number of units for that value.
 */
final class ItemValueTooHighException extends DomainException
{
    private function __construct(public readonly int $quantity, public readonly Money $unitValue)
    {
        parent::__construct('The units of the item times its unit value are worth more than an amount holds');
    }

    public static function for(int $quantity, Money $unitValue): self
    {
        return new self($quantity, $unitValue);
    }
}

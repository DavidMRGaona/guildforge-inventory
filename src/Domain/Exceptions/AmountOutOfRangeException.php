<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;

/**
 * An amount worked out past what an integer of cents holds: refused before computing it, so it
 * never turns into a float
 */
final class AmountOutOfRangeException extends DomainException
{
    public static function product(): self
    {
        return new self('The product of the amount is out of range');
    }

    public static function sum(): self
    {
        return new self('The sum of the amounts is out of range');
    }
}

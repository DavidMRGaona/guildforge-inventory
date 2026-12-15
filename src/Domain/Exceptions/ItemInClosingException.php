<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;

/**
 * An item that was in a closing is never deleted, only retired: the closing names it
 */
final class ItemInClosingException extends DomainException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('The item %s was in a closing of the inventory and cannot be deleted', $id));
    }
}

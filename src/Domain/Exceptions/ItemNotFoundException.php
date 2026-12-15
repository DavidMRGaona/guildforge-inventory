<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;

final class ItemNotFoundException extends DomainException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('No inventory item with id "%s"', $id));
    }
}

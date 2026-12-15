<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;

final class CatalogueEntryNotFoundException extends DomainException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('No catalogue entry with id "%s"', $id));
    }

    /**
     * The category or location an item was being saved with was deleted meanwhile
     */
    public static function goneWhileSaving(): self
    {
        return new self('The category or location of the item was deleted while saving it');
    }
}

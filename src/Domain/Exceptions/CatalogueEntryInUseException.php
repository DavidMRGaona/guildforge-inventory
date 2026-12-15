<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;

/**
 * A category or location some item uses, retired ones included, cannot be deleted
 */
final class CatalogueEntryInUseException extends DomainException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('The catalogue entry "%s" is used by an item', $id));
    }
}

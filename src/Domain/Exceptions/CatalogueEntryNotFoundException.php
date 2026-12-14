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
}

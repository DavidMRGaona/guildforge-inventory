<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;

/**
 * Another category (or location) already has that name, ignoring capitals and surrounding spaces
 */
final class CatalogueNameTakenException extends DomainException
{
    public static function forName(string $name): self
    {
        return new self(sprintf('The catalogue name "%s" is already taken', $name));
    }
}

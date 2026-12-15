<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;

final class ClosingNotFoundException extends DomainException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('No closing of the inventory has the id %s', $id));
    }
}

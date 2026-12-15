<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;
use Modules\Inventory\Domain\Enums\DateRefusal;

final class MovementDateRefusedException extends DomainException
{
    private function __construct(public readonly DateRefusal $reason)
    {
        parent::__construct(sprintf('The date of the movement is refused (%s)', $reason->value));
    }

    public static function because(DateRefusal $reason): self
    {
        return new self($reason);
    }
}

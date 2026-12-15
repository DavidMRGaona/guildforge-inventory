<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;
use Modules\Inventory\Domain\Enums\MovementRefusal;

final class MovementRefusedException extends DomainException
{
    private function __construct(public readonly MovementRefusal $reason)
    {
        parent::__construct(sprintf('The movement is refused (%s)', $reason->value));
    }

    public static function because(MovementRefusal $reason): self
    {
        return new self($reason);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;
use Modules\Inventory\Domain\Enums\ClosingRefusal;

final class ClosingRefusedException extends DomainException
{
    private function __construct(public readonly ClosingRefusal $reason)
    {
        parent::__construct(sprintf('The closing is refused (%s)', $reason->value));
    }

    public static function because(ClosingRefusal $reason): self
    {
        return new self($reason);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use DomainException;
use Modules\Inventory\Domain\Enums\AcquisitionDateRefusal;

final class AcquisitionDateRefusedException extends DomainException
{
    private function __construct(public readonly AcquisitionDateRefusal $reason)
    {
        parent::__construct(sprintf('The acquisition date is refused (%s)', $reason->value));
    }

    public static function because(AcquisitionDateRefusal $reason): self
    {
        return new self($reason);
    }
}

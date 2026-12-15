<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use DateTimeImmutable;
use Modules\Inventory\Domain\Enums\DateRefusal;

/**
 * Whether an item may carry an acquisition date: the panel's field asks it to say why it refuses
 * one, and ItemServiceInterface asks it again before saving. A missing date means unknown and is
 * always allowed; any other is the day of the item's first movement, so MovementDateRule decides.
 */
final readonly class AcquisitionDateRule
{
    public function __construct(
        private MovementDateRule $movementDates,
    ) {}

    public function refusal(?DateTimeImmutable $acquiredOn): ?DateRefusal
    {
        return $acquiredOn instanceof DateTimeImmutable ? $this->movementDates->refusal($acquiredOn) : null;
    }
}

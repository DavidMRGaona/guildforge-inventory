<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use DateTimeImmutable;
use Modules\Inventory\Domain\Enums\DateRefusal;

/**
 * Whether an item may carry an acquisition date: the panel's field asks it to say why it refuses
 * one, and ItemServiceInterface asks it again before saving. A missing date means unknown and is
 * always allowed: such an item enters every closing. MovementDateRule decides the rest.
 */
final readonly class AcquisitionDateRule
{
    public function __construct(
        private MovementDateRule $movementDates,
    ) {}

    /**
     * An item added by hand: never after today, and after the last approved closing. One
     * forgotten then is added with an unknown date or a later one, and its notes tell.
     */
    public function refusal(?DateTimeImmutable $acquiredOn): ?DateRefusal
    {
        return $acquiredOn instanceof DateTimeImmutable ? $this->movementDates->refusal($acquiredOn) : null;
    }

    /**
     * Correcting the date of an item that exists: only never after today. The approved closings
     * keep the copy they made, so correcting it is always allowed.
     */
    public function correctionRefusal(?DateTimeImmutable $acquiredOn): ?DateRefusal
    {
        return $acquiredOn instanceof DateTimeImmutable ? $this->movementDates->futureRefusal($acquiredOn) : null;
    }
}

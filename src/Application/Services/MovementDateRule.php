<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeImmutable;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Repositories\ClosingRepositoryInterface;

/**
 * The one place that decides on which days the inventory may be written. The panel's date fields
 * ask it to say why it refuses one, and the services ask it again before writing.
 *
 * - refusal(): the day a retirement, a relocation, a count adjustment or an import happened, and
 *   the acquisition date of an item added by hand (AcquisitionDateRule). Never after today, and
 *   never on or before the day of the last approved closing: what the assembly approved and what
 *   the inventory says now always agree, so a loss found late is dated on the day it is found.
 * - futureRefusal(): any other day of the inventory, which is only never after today. Correcting
 *   an item's acquisition date is always allowed, since the approved copy keeps what it saw.
 */
final readonly class MovementDateRule
{
    public function __construct(
        private TimezoneServiceInterface $timezones,
        private ClosingRepositoryInterface $closings,
    ) {}

    public function refusal(DateTimeImmutable $occurredOn): ?DateRefusal
    {
        $refusal = $this->futureRefusal($occurredOn);

        if ($refusal instanceof DateRefusal) {
            return $refusal;
        }

        $closedThrough = $this->closedThrough();

        if ($closedThrough instanceof DateTimeImmutable && $occurredOn->format('Y-m-d') <= $closedThrough->format('Y-m-d')) {
            return DateRefusal::ApprovedClosing;
        }

        return null;
    }

    public function futureRefusal(DateTimeImmutable $day): ?DateRefusal
    {
        // Calendar days compared as written: today is the display zone's
        if ($day->format('Y-m-d') > $this->timezones->today()->format('Y-m-d')) {
            return DateRefusal::Future;
        }

        return null;
    }

    /**
     * The day of the last approved closing: refusal() takes only later days. Null while no
     * closing is approved; one waiting for approval restricts nothing.
     */
    public function closedThrough(): ?DateTimeImmutable
    {
        return $this->closings->lastApprovedClosedOn();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeImmutable;
use Modules\Inventory\Domain\Enums\DateRefusal;

/**
 * The one place that decides on which day a movement may be dated: the panel's date fields ask
 * it to say why it refuses one, and ItemServiceInterface asks it again before writing. An
 * acquisition date is the day of the item's first movement, so AcquisitionDateRule asks it too.
 * The closings of the inventory add here that no movement may be dated on or before the last
 * approved one.
 */
final readonly class MovementDateRule
{
    public function __construct(
        private TimezoneServiceInterface $timezones,
    ) {}

    public function refusal(DateTimeImmutable $occurredOn): ?DateRefusal
    {
        // Calendar days compared as written: today is the display zone's
        if ($occurredOn->format('Y-m-d') > $this->timezones->today()->format('Y-m-d')) {
            return DateRefusal::Future;
        }

        return null;
    }
}

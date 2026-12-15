<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeImmutable;
use Modules\Inventory\Domain\Enums\AcquisitionDateRefusal;

/**
 * The one place that decides whether an item may carry an acquisition date: the panel's field
 * asks it to say why it refuses one, and ItemServiceInterface asks it again before saving. A
 * missing date means unknown and is always allowed.
 */
final readonly class AcquisitionDateRule
{
    public function __construct(
        private TimezoneServiceInterface $timezones,
    ) {}

    public function refusal(?DateTimeImmutable $acquiredOn): ?AcquisitionDateRefusal
    {
        if (! $acquiredOn instanceof DateTimeImmutable) {
            return null;
        }

        // Calendar days compared as written: today is the display zone's
        if ($acquiredOn->format('Y-m-d') > $this->timezones->today()->format('Y-m-d')) {
            return AcquisitionDateRefusal::Future;
        }

        return null;
    }
}

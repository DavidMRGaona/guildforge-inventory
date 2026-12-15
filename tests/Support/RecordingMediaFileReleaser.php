<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use App\Application\Media\Services\MediaFileReleaserInterface;

/**
 * Remembers every path released instead of queueing its check
 */
final class RecordingMediaFileReleaser implements MediaFileReleaserInterface
{
    /** @var list<string> */
    public array $released = [];

    public function release(string $storedPath): void
    {
        $this->released[] = $storedPath;
    }
}

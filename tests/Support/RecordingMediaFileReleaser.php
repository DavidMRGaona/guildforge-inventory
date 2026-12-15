<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use App\Application\Media\Services\MediaFileReleaserInterface;
use Illuminate\Support\Facades\DB;

/**
 * Remembers every path released, once the transaction around the release commits, as the core's
 * releaser queues its check: a change rolled back releases nothing
 */
final class RecordingMediaFileReleaser implements MediaFileReleaserInterface
{
    /** @var list<string> */
    public array $released = [];

    public function release(string $storedPath): void
    {
        DB::afterCommit(function () use ($storedPath): void {
            $this->released[] = $storedPath;
        });
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Throwable;

/**
 * Deletes the photos the items let go of (inventory#24). Their folder is hidden from the media
 * library, so the core never deletes them: the module does, as the core does with the avatars it
 * replaces. A photo is deleted once the transaction around the call commits (at once outside one),
 * and only when it lies under the module's folder and no item uses it by then, so a photo copied
 * by «Código de barras» goes with the last item that lets go of it. A rolled back change deletes
 * nothing, an impersonation deletes nothing, and a failure is logged and never reaches the save.
 */
final readonly class InventoryPhotoFiles
{
    /** The disk the photo field uploads to */
    public const string DISK = 'images';

    /** Every folder of the module: nothing outside it is ever deleted */
    public const string FOLDER = 'inventory/';

    public function __construct(
        private ItemRepositoryInterface $items,
        private ImpersonationContextInterface $impersonation,
        private FilesystemFactory $filesystems,
    ) {}

    public function deleteWhenUnused(string $storedPath): void
    {
        // An image of another folder was chosen from the media library before inventory#24: the core's
        if (! self::isOwn($storedPath)) {
            return;
        }

        DB::afterCommit(fn () => $this->deleteIfUnused($storedPath));
    }

    /**
     * Whether a stored path lies in the module's folder, written as the upload field writes it:
     * relative, with no way out of the folder
     */
    public static function isOwn(string $storedPath): bool
    {
        return str_starts_with($storedPath, self::FOLDER)
            && $storedPath !== self::FOLDER
            && ! str_contains($storedPath, '\\')
            && ! str_contains($storedPath, '//')
            && ! in_array('..', explode('/', $storedPath), true);
    }

    private function deleteIfUnused(string $storedPath): void
    {
        try {
            // The safety net already discards writes while impersonating; this never relies on it
            if ($this->impersonation->isActive() || $this->items->anyWithPhoto($storedPath)) {
                return;
            }

            if (! $this->filesystems->disk(self::DISK)->delete($storedPath)) {
                $this->warn($storedPath, null);
            }
        } catch (Throwable $e) {
            $this->warn($storedPath, $e);
        }
    }

    private function warn(string $storedPath, ?Throwable $e): void
    {
        Log::warning('[Inventory] A photo no item uses could not be deleted; it was kept.', [
            'path' => $storedPath,
            'exception' => $e instanceof Throwable ? $e::class : null,
        ]);
    }
}

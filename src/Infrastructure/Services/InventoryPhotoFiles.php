<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Media\Services\MediaFileIdResolverInterface;
use App\Application\Media\Services\MediaSourceRegistryInterface;
use App\Domain\Media\ValueObjects\MediaFileId;
use App\Infrastructure\Media\Persistence\Eloquent\Models\MediaUsageModel;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Inventory\Application\Services\ItemPhotoFilesInterface;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Throwable;

/**
 * Deletes the photos the items let go of (inventory#24), as the core does with the avatars it
 * replaces. A photo is deleted only when nothing uses it by then: no item, so a photo copied by
 * «Código de barras» goes with the last item that lets go of it, and nothing else on the site,
 * since the folder was offered for reuse before inventory#24 and another record may have chosen
 * one of its photos. That is asked of every active media source and of the core's index, whose
 * usages of any other type keep it too: a disabled module's among them, and one the index has not
 * caught up with. Like the core's own deletion it fails closed: without a media prefix, or with a
 * source that cannot be built or cannot answer, the photo is kept.
 */
final readonly class InventoryPhotoFiles implements ItemPhotoFilesInterface
{
    /** The disk the photo field uploads to */
    public const string DISK = 'images';

    public function __construct(
        private ItemRepositoryInterface $items,
        private ImpersonationContextInterface $impersonation,
        private FilesystemFactory $filesystems,
        private MediaSourceRegistryInterface $mediaSources,
        private MediaFileIdResolverInterface $fileIds,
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

            if (! $this->noMediaSourceUses($storedPath)) {
                return;
            }

            if (! $this->filesystems->disk(self::DISK)->delete($storedPath)) {
                $this->warn($storedPath, null);

                return;
            }

            Log::info('[Inventory] A photo nothing used any more was deleted.', ['path' => $storedPath]);
        } catch (Throwable $e) {
            $this->warn($storedPath, $e);
        }
    }

    /**
     * Whether every media source of the site, the module's own included, says it does not use the
     * file, and the core's index keeps no usage of it but the module's own. Without a prefix the
     * site may share its store with another one, as the core refuses then; a source that cannot be
     * built cannot say so; one that throws lets the throw through, so the photo is kept and the
     * failure logged
     */
    private function noMediaSourceUses(string $storedPath): bool
    {
        $id = $this->fileIds->prefix() === '' ? null : $this->fileIds->fromStoredPath($storedPath);

        if (! $id instanceof MediaFileId || $this->mediaSources->unresolved() !== []) {
            $this->warn($storedPath, null);

            return false;
        }

        $indexedElsewhere = MediaUsageModel::query()
            ->where('file_id', $id->value)
            ->where('source_type', '!=', self::MEDIA_SOURCE_TYPE)
            ->exists();

        return ! $indexedElsewhere && array_all($this->mediaSources->sources(), fn ($source) => ! $source->usesFile($id));
    }

    private function warn(string $storedPath, ?Throwable $e): void
    {
        Log::warning('[Inventory] A photo no item uses could not be deleted; it was kept.', [
            'path' => $storedPath,
            'exception' => $e instanceof Throwable ? $e::class : null,
        ]);
    }
}

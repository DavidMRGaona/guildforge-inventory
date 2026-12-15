<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Media;

use App\Application\Media\Contracts\ReleasesMediaThroughCoreInterface;
use App\Application\Media\Contracts\ShowsMediaPreviews;
use App\Infrastructure\Media\Sources\EloquentColumnMediaSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

/**
 * «Fotos del inventario»: the optional photo of each item, uploaded to
 * "inventory/items/<year>/<month>/" or chosen from the media library. Every item counts, retired
 * ones included. ItemServiceInterface releases a replaced photo, and that of a deleted item,
 * through the core, which keeps it while anyone else uses it. Photos of material show their
 * previews: nothing in them is sensitive.
 */
final class InventoryItemPhotoMediaSource extends EloquentColumnMediaSource implements ReleasesMediaThroughCoreInterface, ShowsMediaPreviews
{
    /** Stored with each usage: never rename it */
    public const string TYPE = 'inventory.items';

    /** Every folder of the module */
    public const string FOLDER = 'inventory/';

    /** Where the panel uploads photos (with the year and month below it) */
    public const string ITEMS_FOLDER = self::FOLDER.'items/';

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return (string) __('inventory::messages.media.source');
    }

    public function folders(): array
    {
        return [self::FOLDER];
    }

    /**
     * No rich editor writes into the module's folder.
     *
     * @return list<string>
     */
    public function excludedSubfolders(): array
    {
        return [];
    }

    protected function modelClass(): string
    {
        return InventoryItemModel::class;
    }

    protected function column(): string
    {
        return 'image_public_id';
    }

    protected function role(): string
    {
        return (string) __('inventory::messages.media.role');
    }

    protected function titleOf(Model $record): string
    {
        return (string) $record->getAttribute('name');
    }

    protected function editUrlOf(Model $record, object $user): ?string
    {
        if (! Gate::forUser($user)->allows('update', $record)) {
            return null;
        }

        return InventoryItemResource::getUrl('edit', ['record' => $record]);
    }
}

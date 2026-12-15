<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Media;

use App\Infrastructure\Media\Sources\EloquentColumnMediaSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Application\Services\ItemPhotoFilesInterface;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

/**
 * «Fotos del inventario»: the optional photo of each item, uploaded to
 * "inventory/items/<year>/<month>/" or copied from another item by «Código de barras». Hidden, as
 * the core's avatars are (inventory#24): the media library never lists the folder, never offers its
 * files for reuse and never deletes them. The module deletes a photo itself once nothing uses it
 * (ItemPhotoFilesInterface). The source still tells the core which files the items use, every item
 * counting, retired ones included, so an image chosen from the library before stays in use there.
 */
final class InventoryItemPhotoMediaSource extends EloquentColumnMediaSource
{
    /** Stored with each usage: never rename it */
    public const string TYPE = ItemPhotoFilesInterface::MEDIA_SOURCE_TYPE;

    /** Every folder of the module */
    public const string FOLDER = ItemPhotoFilesInterface::FOLDER;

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

    public function hidden(): bool
    {
        return true;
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

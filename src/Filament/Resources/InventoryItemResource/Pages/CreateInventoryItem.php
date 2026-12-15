<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryItemResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Support\ItemFormData;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

final class CreateInventoryItem extends CreateRecord
{
    use SavesThroughItemService;

    protected static string $resource = InventoryItemResource::class;

    /**
     * Through the service, which records the acquisition in the same transaction
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth()->id();

        /** @var InventoryItem $item */
        $item = $this->saveThroughService(static fn (): InventoryItem => app(ItemServiceInterface::class)->create(
            ItemFormData::newItem($data),
            is_string($actor) ? $actor : null,
        ));

        return InventoryItemModel::query()->findOrFail($item->id);
    }
}

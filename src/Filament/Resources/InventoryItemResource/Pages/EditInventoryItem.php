<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryItemResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Support\ItemFormData;

final class EditInventoryItem extends EditRecord
{
    use SavesThroughItemService;

    protected static string $resource = InventoryItemResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [InventoryItemResource::deleteAction(DeleteAction::make())];
    }

    /**
     * Through the service, which records what changed; only the item's details travel, so a
     * quantity or a location in the form's state is never saved
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = auth()->id();

        $this->saveThroughService(static fn (): InventoryItem => app(ItemServiceInterface::class)->update(
            (string) $record->getKey(),
            ItemFormData::details($data),
            is_string($actor) ? $actor : null,
        ));

        return $record->refresh();
    }
}

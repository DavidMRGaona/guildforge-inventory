<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryItemResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Support\ItemFormData;
use Modules\Inventory\Filament\Support\ItemMovementActions;

final class EditInventoryItem extends EditRecord
{
    use SavesThroughItemService;

    protected static string $resource = InventoryItemResource::class;

    /**
     * The history and, grouped so the header fits a phone, what changes the units or the location
     *
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        return [
            ItemMovementActions::history(),
            ActionGroup::make([
                ItemMovementActions::retire(),
                ItemMovementActions::relocate(),
                ItemMovementActions::adjustCount(),
            ])
                ->label(ItemMovementActions::text('group'))
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->button(),
            InventoryItemResource::deleteAction(DeleteAction::make()),
        ];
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

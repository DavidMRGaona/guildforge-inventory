<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryItemResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use App\Http\Middleware\AllowCameraOnThisPage;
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
    use HasKnowledgeGuideAction;
    use LooksUpBarcodes;
    use SavesThroughItemService;

    protected static string $resource = InventoryItemResource::class;

    /** «Escanear» reads the barcode with the camera: open on this page only */
    protected static string|array $routeMiddleware = [AllowCameraOnThisPage::class];

    /**
     * The history and, grouped so the header fits a phone, what changes the units or the location
     *
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([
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
            $this->knowledgeGuideAction('inventory.panel.items'),
        ]);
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

        $this->saveWithBarcodeData($data, fn (array $data): InventoryItem => $this->saveThroughService(static fn (): InventoryItem => app(ItemServiceInterface::class)->update(
            (string) $record->getKey(),
            ItemFormData::details($data),
            is_string($actor) ? $actor : null,
        )));

        return $record->refresh();
    }

    protected function mayLookUpBarcodes(): bool
    {
        return InventoryItemResource::canEdit($this->getRecord());
    }

    protected function barcodeLookupExceptItemId(): string
    {
        return (string) $this->getRecord()->getKey();
    }

    protected function photoOnRecord(): ?string
    {
        $photo = $this->getRecord()->getAttribute('image_public_id');

        return is_string($photo) && $photo !== '' ? $photo : null;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryItemResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use App\Http\Middleware\AllowCameraOnThisPage;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Support\ItemFormData;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

final class CreateInventoryItem extends CreateRecord
{
    use HasKnowledgeGuideAction;
    use LooksUpBarcodes;
    use SavesThroughItemService;

    protected static string $resource = InventoryItemResource::class;

    /** «Escanear» reads the barcode with the camera: open on this page only */
    protected static string|array $routeMiddleware = [AllowCameraOnThisPage::class];

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('inventory.panel.items')]);
    }

    /**
     * Through the service, which records the acquisition in the same transaction; with the
     * book's cover when a book filled the form
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth()->id();

        /** @var InventoryItem $item */
        $item = $this->saveWithBarcodeData($data, fn (array $data): InventoryItem => $this->saveThroughService(static fn (): InventoryItem => app(ItemServiceInterface::class)->create(
            ItemFormData::newItem($data),
            is_string($actor) ? $actor : null,
        )));

        return InventoryItemModel::query()->findOrFail($item->id);
    }

    protected function mayLookUpBarcodes(): bool
    {
        return InventoryItemResource::canCreate();
    }

    protected function barcodeLookupExceptItemId(): null
    {
        return null;
    }

    protected function photoOnRecord(): null
    {
        return null;
    }
}

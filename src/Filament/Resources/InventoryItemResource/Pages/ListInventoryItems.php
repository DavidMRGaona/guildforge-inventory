<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryItemResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Filament\Actions\ImportItemsAction;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Support\ExportActions;

final class ListInventoryItems extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = InventoryItemResource::class;

    /**
     * A refused confirmation of «Importar» deletes the upload too: Filament has no hook for it
     *
     * @param  array<string, mixed>  $arguments
     */
    public function callMountedAction(array $arguments = []): mixed
    {
        try {
            return parent::callMountedAction($arguments);
        } catch (ValidationException $exception) {
            ImportItemsAction::forgetAfterFailedConfirmation($this);

            throw $exception;
        }
    }

    /**
     * Closing or cancelling «Importar» deletes the upload it holds
     */
    public function unmountAction(string|bool|null $cancelParentActions = null): void
    {
        ImportItemsAction::forgetWhenClosing($this);

        parent::unmountAction($cancelParentActions);
    }

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([
            CreateAction::make(),
            ImportItemsAction::make(),
            ExportActions::inventory(),
            $this->knowledgeGuideAction('inventory.panel.items'),
        ]);
    }
}

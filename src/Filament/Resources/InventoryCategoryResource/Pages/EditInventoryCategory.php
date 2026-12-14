<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Application\DTOs\CategoryDataDTO;
use Modules\Inventory\Application\Services\CategoryServiceInterface;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource;

final class EditInventoryCategory extends EditRecord
{
    protected static string $resource = InventoryCategoryResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [InventoryCategoryResource::deleteAction(DeleteAction::make())];
    }

    /**
     * Through the service, which trims the name and checks it again; the position is kept
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            app(CategoryServiceInterface::class)->update((string) $record->getKey(), new CategoryDataDTO($this->text($data, 'name')));
        } catch (CatalogueNameTakenException) {
            throw ValidationException::withMessages(['data.name' => __('inventory::messages.catalogues.validation.name_taken')]);
        }

        return $record->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function text(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_string($value) ? $value : '';
    }
}

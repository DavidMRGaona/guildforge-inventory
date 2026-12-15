<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\LocationDataDTO;
use Modules\Inventory\Application\Services\LocationServiceInterface;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;

final class CreateInventoryLocation extends CreateRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = InventoryLocationResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('inventory.panel.overview')]);
    }

    /**
     * Through the service, which trims the name, checks it again and puts the new location last
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            $created = app(LocationServiceInterface::class)->create(new LocationDataDTO($this->text($data, 'name'), $this->text($data, 'description')));
        } catch (CatalogueNameTakenException) {
            throw ValidationException::withMessages(['data.name' => __('inventory::messages.catalogues.validation.name_taken')]);
        } catch (InvalidArgumentException) {
            // The field's rule refuses it first; a value that slips past it is still no 500
            throw ValidationException::withMessages(['data.name' => __('inventory::messages.catalogues.validation.name_blank')]);
        }

        return InventoryLocationModel::query()->findOrFail($created->id);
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

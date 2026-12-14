<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource;

final class ListInventoryCategories extends ListRecords
{
    protected static string $resource = InventoryCategoryResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}

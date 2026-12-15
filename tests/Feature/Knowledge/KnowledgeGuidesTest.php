<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Knowledge;

use Modules\Inventory\Filament\Resources\InventoryCategoryResource;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The module's help guides pass the knowledge base lint, so CI blocks a broken one.
 */
final class KnowledgeGuidesTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    public function test_guides_are_valid(): void
    {
        // The guides' buttons open the module's panel pages, routed only once they are on the panel
        $this->registerOnAdminPanel([
            InventoryItemResource::class,
            InventoryClosingResource::class,
            InventoryCategoryResource::class,
            InventoryLocationResource::class,
        ]);

        $this->assertModuleKnowledgeGuidesAreValid('inventory');
    }
}

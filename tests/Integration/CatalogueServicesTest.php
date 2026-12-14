<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Modules\Inventory\Application\DTOs\CategoryDataDTO;
use Modules\Inventory\Application\DTOs\LocationDataDTO;
use Modules\Inventory\Application\Services\CategoryServiceInterface;
use Modules\Inventory\Application\Services\LocationServiceInterface;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The services are the one way categories and locations are written, so the rules hold
 * whatever calls them: names trimmed and unique ignoring capitals, new entries last.
 */
final class CatalogueServicesTest extends ModuleTestCase
{
    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    public function test_categories_are_created_last_renamed_and_deleted(): void
    {
        $service = $this->app->make(CategoryServiceInterface::class);

        $first = $service->create(new CategoryDataDTO('  Mobiliario '));
        $second = $service->create(new CategoryDataDTO('Libros y manuales'));

        $this->assertSame('Mobiliario', $first->name->value);
        $this->assertSame(1, $first->sort);
        $this->assertSame(2, $second->sort);

        $renamed = $service->update($first->id, new CategoryDataDTO('Muebles'));
        $this->assertSame('Muebles', $renamed->name->value);
        $this->assertSame(1, $renamed->sort);
        $this->assertSame('Muebles', InventoryCategoryModel::query()->findOrFail($first->id)->name);

        $service->delete($second->id);
        $this->assertNull(InventoryCategoryModel::query()->find($second->id));
    }

    public function test_a_category_name_is_unique_ignoring_capitals_and_surrounding_spaces(): void
    {
        $service = $this->app->make(CategoryServiceInterface::class);
        $category = $service->create(new CategoryDataDTO('Álbumes'));

        $this->assertTrue($service->isNameTaken(' ÁLBUMES '));
        $this->assertFalse($service->isNameTaken('álbumes', exceptId: $category->id));
        $this->assertFalse($service->isNameTaken('Álbum'));

        $this->expectException(CatalogueNameTakenException::class);

        $service->create(new CategoryDataDTO('álbumes'));
    }

    public function test_a_category_cannot_take_the_name_of_another(): void
    {
        $service = $this->app->make(CategoryServiceInterface::class);
        $service->create(new CategoryDataDTO('Mobiliario'));
        $other = $service->create(new CategoryDataDTO('Libros'));

        try {
            $service->update($other->id, new CategoryDataDTO('MOBILIARIO'));
            $this->fail('The name of another category was taken');
        } catch (CatalogueNameTakenException) {
            $this->assertSame('Libros', InventoryCategoryModel::query()->findOrFail($other->id)->name);
        }
    }

    public function test_an_unknown_category_is_reported(): void
    {
        $this->expectException(CatalogueEntryNotFoundException::class);

        $this->app->make(CategoryServiceInterface::class)->delete('0193b2a4-0000-7000-8000-000000000000');
    }

    public function test_locations_keep_an_optional_description(): void
    {
        $service = $this->app->make(LocationServiceInterface::class);

        $location = $service->create(new LocationDataDTO(' Armario ', '  En la sala grande '));
        $this->assertSame('Armario', $location->name->value);
        $this->assertSame('En la sala grande', $location->description);
        $this->assertSame(1, $location->sort);

        $edited = $service->update($location->id, new LocationDataDTO('Armario', '   '));
        $this->assertNull($edited->description);
        $this->assertNull(InventoryLocationModel::query()->findOrFail($location->id)->description);

        $service->delete($location->id);
        $this->assertSame(0, InventoryLocationModel::query()->count());
    }

    public function test_a_location_name_is_unique_ignoring_capitals_and_surrounding_spaces(): void
    {
        $service = $this->app->make(LocationServiceInterface::class);
        $service->create(new LocationDataDTO('Almacén', null));

        $this->assertTrue($service->isNameTaken('almacén '));

        $this->expectException(CatalogueNameTakenException::class);

        $service->create(new LocationDataDTO(' ALMACÉN', null));
    }

    public function test_categories_and_locations_may_share_a_name(): void
    {
        $this->app->make(CategoryServiceInterface::class)->create(new CategoryDataDTO('Almacén'));

        $this->assertFalse($this->app->make(LocationServiceInterface::class)->isNameTaken('Almacén'));
    }
}

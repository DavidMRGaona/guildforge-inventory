<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Modules\Inventory\Application\Services\CategoryServiceInterface;
use Modules\Inventory\Application\Services\LocationServiceInterface;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryInUseException;
use Modules\Inventory\Domain\Repositories\CategoryRepositoryInterface;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A category or location some item uses cannot be deleted, not even when every such item is
 * retired: the services refuse it with a message, and the foreign keys stop an item added
 * meanwhile the same way, never with a database error.
 */
final class CatalogueInUseTest extends ModuleTestCase
{
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    /**
     * @return array<string, array{int}>
     */
    public static function quantities(): array
    {
        return [
            'an item in force' => [3],
            'a retired item' => [0],
        ];
    }

    #[DataProvider('quantities')]
    public function test_a_category_with_an_item_is_not_deleted(int $quantity): void
    {
        $category = $this->aCategory();
        $this->anItem(['category_id' => $category->id, 'quantity' => $quantity]);
        $service = $this->app->make(CategoryServiceInterface::class);

        $this->assertTrue($service->isInUse($category->id));

        try {
            $service->delete($category->id);
            $this->fail('A category in use was deleted');
        } catch (CatalogueEntryInUseException) {
        }

        $this->assertModelExists($category);
    }

    #[DataProvider('quantities')]
    public function test_a_location_with_an_item_is_not_deleted(int $quantity): void
    {
        $location = $this->aLocation();
        $this->anItem(['location_id' => $location->id, 'quantity' => $quantity]);
        $service = $this->app->make(LocationServiceInterface::class);

        $this->assertTrue($service->isInUse($location->id));

        try {
            $service->delete($location->id);
            $this->fail('A location in use was deleted');
        } catch (CatalogueEntryInUseException) {
        }

        $this->assertModelExists($location);
    }

    public function test_without_items_they_are_deleted(): void
    {
        $category = $this->aCategory();
        $location = $this->aLocation();
        $this->anItem(['category_id' => $this->aCategory('Otra', 2)->id, 'location_id' => $this->aLocation('Otro', 2)->id]);

        $this->assertFalse($this->app->make(CategoryServiceInterface::class)->isInUse($category->id));
        $this->assertFalse($this->app->make(LocationServiceInterface::class)->isInUse($location->id));

        $this->app->make(CategoryServiceInterface::class)->delete($category->id);
        $this->app->make(LocationServiceInterface::class)->delete($location->id);

        $this->assertModelMissing($category);
        $this->assertModelMissing($location);
    }

    public function test_an_item_added_after_the_check_is_stopped_by_the_database_and_reported_the_same_way(): void
    {
        $category = $this->aCategory();
        $location = $this->aLocation();
        $this->anItem(['category_id' => $category->id, 'location_id' => $location->id]);

        try {
            $this->app->make(CategoryRepositoryInterface::class)->delete($category->id);
            $this->fail('The foreign key let a category in use go');
        } catch (CatalogueEntryInUseException) {
        }

        try {
            $this->app->make(LocationRepositoryInterface::class)->delete($location->id);
            $this->fail('The foreign key let a location in use go');
        } catch (CatalogueEntryInUseException) {
        }

        // The refused delete ran in a savepoint: the surrounding transaction goes on
        $this->assertSame(1, InventoryCategoryModel::query()->count());
        $this->assertSame(1, InventoryLocationModel::query()->count());
    }
}

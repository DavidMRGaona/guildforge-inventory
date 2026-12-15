<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use App\Application\Media\Services\MediaCatalogInterface;
use App\Application\Media\Services\MediaFileIdResolverInterface;
use App\Infrastructure\Media\Services\CloudinaryMediaFileIdResolver;
use InvalidArgumentException;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Media\InMemoryMediaCatalog;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An item's barcode, kept as Barcode normalises it and corrected like any other detail; and the
 * photo copied from another item with the same code, which both then share: the core's release
 * keeps it while any item still uses it
 */
final class ItemBarcodeTest extends ModuleTestCase
{
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private const string PHOTO = 'inventory/items/2026/06/shared.jpg';

    private const string PHOTO_ID = 'inventory/items/2026/06/shared';

    public function test_a_barcode_is_kept_in_its_normal_form(): void
    {
        $category = $this->aCategory();
        $location = $this->aLocation();

        $item = $this->service()->create($this->newItem($category->id, $location->id, overrides: ['barcode' => '0-306-40615-2']), null);

        $this->assertSame('9780306406157', InventoryItemModel::query()->findOrFail($item->id)->barcode);
        $this->assertSame('9780306406157', $item->details->barcode?->value);
    }

    public function test_a_malformed_barcode_saves_nothing(): void
    {
        $category = $this->aCategory();
        $location = $this->aLocation();

        try {
            $this->service()->create($this->newItem($category->id, $location->id, overrides: ['barcode' => '9788445071794']), null);
            $this->fail('A wrong check digit was saved');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, InventoryItemModel::query()->count());
        }
    }

    public function test_a_corrected_barcode_is_recorded_in_the_history(): void
    {
        $item = $this->anItem(['barcode' => '8436990364051']);

        $this->service()->update($item->id, $this->details($item->category_id, ['barcode' => '9788445071793']), null);
        $this->service()->update($item->id, $this->details($item->category_id, ['barcode' => '']), null);

        $changes = InventoryMovementModel::query()->where('item_id', $item->id)->orderBy('id')->pluck('changes')->all();
        $this->assertCount(2, $changes);
        $this->assertSame(['barcode' => ['from' => '8436990364051', 'to' => '9788445071793']], $changes[0]);
        $this->assertSame(['barcode' => ['from' => '9788445071793', 'to' => null]], $changes[1]);
        $this->assertNull($item->refresh()->barcode);
    }

    public function test_a_shared_photo_survives_the_deletion_of_one_of_its_items(): void
    {
        $catalog = $this->catalogWithThePhoto();
        $first = $this->anItem(['name' => 'Primera copia', 'barcode' => '9788445071793', 'image_public_id' => self::PHOTO]);
        $copy = $this->anItem(['name' => 'Segunda copia', 'barcode' => '9788445071793', 'image_public_id' => self::PHOTO]);

        $this->service()->delete($first->id);

        $this->assertSame([], $catalog->destroyed);
        $this->assertArrayHasKey(self::PHOTO_ID, $catalog->assets);

        // Once nobody uses it, the same release deletes it: the check above was a real one
        $this->service()->delete($copy->id);

        $this->assertSame([self::PHOTO_ID], $catalog->destroyed);
    }

    public function test_a_shared_photo_survives_one_item_changing_its_photo(): void
    {
        $catalog = $this->catalogWithThePhoto();
        $first = $this->anItem(['barcode' => '9788445071793', 'image_public_id' => self::PHOTO]);
        $this->anItem(['barcode' => '9788445071793', 'image_public_id' => self::PHOTO]);

        $this->service()->update($first->id, $this->details($first->category_id, ['imagePublicId' => null]), null);

        $this->assertSame([], $catalog->destroyed);
        $this->assertArrayHasKey(self::PHOTO_ID, $catalog->assets);
    }

    /**
     * The core's own releaser and deletion service, with the catalog in memory: the release job
     * runs at once on the test queue
     */
    private function catalogWithThePhoto(): InMemoryMediaCatalog
    {
        $this->app->instance(MediaFileIdResolverInterface::class, new CloudinaryMediaFileIdResolver('site'));
        $catalog = new InMemoryMediaCatalog;
        $catalog->add(self::PHOTO_ID);
        $this->app->instance(MediaCatalogInterface::class, $catalog);

        return $catalog;
    }

    private function service(): ItemServiceInterface
    {
        return $this->app->make(ItemServiceInterface::class);
    }
}

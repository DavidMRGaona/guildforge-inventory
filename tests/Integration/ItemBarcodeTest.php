<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An item's barcode, kept as Barcode normalises it and corrected like any other detail; and the
 * photo copied from another item with the same code, which both then share: it is kept while any
 * item still uses it
 */
final class ItemBarcodeTest extends ModuleTestCase
{
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private const string PHOTO = 'inventory/items/2026/06/shared.jpg';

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
        $this->storeThePhoto();
        $first = $this->anItem(['name' => 'Primera copia', 'barcode' => '9788445071793', 'image_public_id' => self::PHOTO]);
        $copy = $this->anItem(['name' => 'Segunda copia', 'barcode' => '9788445071793', 'image_public_id' => self::PHOTO]);

        $this->service()->delete($first->id);

        Storage::disk('images')->assertExists(self::PHOTO);

        // Once no item uses it, the same deletion takes it: the check above was a real one
        $this->service()->delete($copy->id);

        Storage::disk('images')->assertMissing(self::PHOTO);
    }

    public function test_a_shared_photo_survives_one_item_changing_its_photo(): void
    {
        $this->storeThePhoto();
        $first = $this->anItem(['barcode' => '9788445071793', 'image_public_id' => self::PHOTO]);
        $this->anItem(['barcode' => '9788445071793', 'image_public_id' => self::PHOTO]);

        $this->service()->update($first->id, $this->details($first->category_id, ['imagePublicId' => null]), null);

        Storage::disk('images')->assertExists(self::PHOTO);
    }

    private function storeThePhoto(): void
    {
        Storage::fake('images');
        Storage::disk('images')->put(self::PHOTO, 'jpeg');
    }

    private function service(): ItemServiceInterface
    {
        return $this->app->make(ItemServiceInterface::class);
    }
}

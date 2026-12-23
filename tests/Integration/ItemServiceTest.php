<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Mockery;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Exceptions\AcquisitionDateRefusedException;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\ItemNotFoundException;
use Modules\Inventory\Domain\Repositories\CategoryRepositoryInterface;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\VanishingCategoryRepository;
use Modules\Inventory\Tests\Support\VanishingLocationRepository;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The service is the one way items are written: every change leaves its movement in the same
 * transaction, and a photo the item lets go of is deleted once it commits and no item uses it.
 */
final class ItemServiceTest extends ModuleTestCase
{
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private InventoryCategoryModel $category;

    private InventoryLocationModel $location;

    private UserModel $actor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('images');
        Storage::disk('images')->put('inventory/items/2026/06/a.jpg', 'jpeg');
        Storage::disk('images')->put('inventory/items/2026/06/b.jpg', 'jpeg');
        $this->travelTo('2026-06-15 10:00:00');

        $this->category = $this->aCategory();
        $this->location = $this->aLocation();
        $this->actor = UserModel::factory()->create();
    }

    public function test_adding_an_item_records_its_acquisition_with_every_unit(): void
    {
        $item = $this->service()->create(
            $this->newItem($this->category->id, $this->location->id, 6, ['acquiredOn' => '2025-11-03', 'unitValue' => '12.5']),
            $this->actor->id,
        );

        $stored = InventoryItemModel::query()->findOrFail($item->id);
        $this->assertSame(6, $stored->quantity);
        $this->assertSame(6, $stored->initial_quantity);
        $this->assertSame('12.50', $stored->unit_value);
        $this->assertSame('2025-11-03', $stored->acquired_on?->format('Y-m-d'));
        $this->assertSame($this->actor->id, $stored->created_by);

        $movement = InventoryMovementModel::query()->where('item_id', $item->id)->sole();
        $this->assertSame('acquired', $movement->type);
        $this->assertSame(6, $movement->quantity_delta);
        $this->assertSame('2025-11-03', $movement->occurred_on->format('Y-m-d'));
        $this->assertSame($this->actor->id, $movement->actor_id);
        $this->assertNull($movement->changes);
    }

    public function test_an_item_of_unknown_date_is_recorded_as_acquired_today_in_the_display_zone(): void
    {
        // 23:30 in UTC is already the next day in the display zone (Madrid in the tests)
        $this->travelTo(Carbon::parse('2026-06-15 23:30:00', 'UTC'));

        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id), null);

        $this->assertNull(InventoryItemModel::query()->findOrFail($item->id)->acquired_on);
        $this->assertSame('2026-06-16', InventoryMovementModel::query()->where('item_id', $item->id)->sole()->occurred_on->format('Y-m-d'));
    }

    public function test_a_movement_that_cannot_be_written_leaves_no_item(): void
    {
        $this->app->instance(MovementRepositoryInterface::class, new class implements MovementRepositoryInterface
        {
            public function record(Movement $movement): void
            {
                throw new RuntimeException('The history could not be written');
            }
        });

        try {
            $this->service()->create($this->newItem($this->category->id, $this->location->id), null);
            $this->fail('The failure was swallowed');
        } catch (RuntimeException $exception) {
            $this->assertSame('The history could not be written', $exception->getMessage());
        }

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_a_correction_whose_movement_cannot_be_written_changes_nothing_and_deletes_nothing(): void
    {
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['imagePublicId' => 'inventory/items/2026/06/a.jpg']), null);
        $this->app->instance(MovementRepositoryInterface::class, new class implements MovementRepositoryInterface
        {
            public function record(Movement $movement): void
            {
                throw new RuntimeException('The history could not be written');
            }
        });

        try {
            $this->service()->update($item->id, $this->details($this->category->id, ['name' => 'Otro nombre']), null);
            $this->fail('The failure was swallowed');
        } catch (RuntimeException $exception) {
            $this->assertSame('The history could not be written', $exception->getMessage());
        }

        $stored = InventoryItemModel::query()->findOrFail($item->id);
        $this->assertSame('Sillas plegables', $stored->name);
        $this->assertSame('inventory/items/2026/06/a.jpg', $stored->image_public_id);
        Storage::disk('images')->assertExists('inventory/items/2026/06/a.jpg');
    }

    public function test_a_category_deleted_while_adding_is_reported_not_left_to_the_database(): void
    {
        $this->app->bind(CategoryRepositoryInterface::class, VanishingCategoryRepository::class);

        try {
            $this->service()->create($this->newItem($this->category->id, $this->location->id), null);
            $this->fail('An item was added to a deleted category');
        } catch (CatalogueEntryNotFoundException) {
        }

        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_a_location_deleted_while_adding_is_reported_not_left_to_the_database(): void
    {
        $this->app->bind(LocationRepositoryInterface::class, VanishingLocationRepository::class);

        try {
            $this->service()->create($this->newItem($this->category->id, $this->location->id), null);
            $this->fail('An item was added to a deleted location');
        } catch (CatalogueEntryNotFoundException) {
        }

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_a_category_deleted_while_correcting_is_reported_not_left_to_the_database(): void
    {
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id), null);
        $other = $this->aCategory('Libros y manuales', 2);
        $this->app->bind(CategoryRepositoryInterface::class, VanishingCategoryRepository::class);

        try {
            $this->service()->update($item->id, $this->details($other->id), null);
            $this->fail('An item was moved to a deleted category');
        } catch (CatalogueEntryNotFoundException) {
        }

        $this->assertSame($this->category->id, InventoryItemModel::query()->findOrFail($item->id)->category_id);
        $this->assertSame(1, InventoryMovementModel::query()->count());
    }

    public function test_a_future_acquisition_date_is_refused(): void
    {
        try {
            $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['acquiredOn' => '2026-06-16']), null);
            $this->fail('A future date was accepted');
        } catch (AcquisitionDateRefusedException) {
            // The only reason so far: a future day
        }

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_an_unknown_category_or_location_is_reported_not_left_to_the_database(): void
    {
        try {
            $this->service()->create($this->newItem('0193b2a4-0000-7000-8000-000000000000', $this->location->id), null);
            $this->fail('An unknown category was accepted');
        } catch (CatalogueEntryNotFoundException) {
        }

        $this->expectException(CatalogueEntryNotFoundException::class);

        $this->service()->create($this->newItem($this->category->id, '0193b2a4-0000-7000-8000-000000000000'), null);
    }

    public function test_malformed_values_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['unitValue' => '1.005']), null);
    }

    public function test_a_correction_records_each_changed_field_before_and_after(): void
    {
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['unitValue' => '10']), null);
        $other = $this->aCategory('Libros y manuales', 2);

        $this->service()->update($item->id, $this->details($other->id, [
            'name' => 'Sillas de tijera',
            'unitValue' => '10.00',
            'acquiredOn' => '2024-02-29',
            'condition' => 'worn',
        ]), $this->actor->id);

        $movement = InventoryMovementModel::query()->where('item_id', $item->id)->where('type', '!=', 'acquired')->sole();
        $this->assertSame('corrected', $movement->type);
        $this->assertSame([
            'name' => ['from' => 'Sillas plegables', 'to' => 'Sillas de tijera'],
            // By name, so the history reads the same after the category is renamed or deleted
            'category' => ['from' => 'Mobiliario', 'to' => 'Libros y manuales'],
            'condition' => ['from' => 'good', 'to' => 'worn'],
            'acquired_on' => ['from' => null, 'to' => '2024-02-29'],
        ], $movement->changes);
        $this->assertNull($movement->quantity_delta);
        $this->assertSame('2026-06-15', $movement->occurred_on->format('Y-m-d'));
        $this->assertSame($this->actor->id, $movement->actor_id);
        $this->assertSame('Sillas de tijera', InventoryItemModel::query()->findOrFail($item->id)->name);
    }

    public function test_a_change_of_the_condition_alone_is_recorded_as_such(): void
    {
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id), null);

        $this->service()->update($item->id, $this->details($this->category->id, ['condition' => 'unusable']), null);

        $movement = InventoryMovementModel::query()->where('item_id', $item->id)->where('type', '!=', 'acquired')->sole();
        $this->assertSame('condition_changed', $movement->type);
        $this->assertSame(['condition' => ['from' => 'good', 'to' => 'unusable']], $movement->changes);
    }

    public function test_saving_without_changes_records_nothing(): void
    {
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['description' => 'Diez sillas']), null);

        // The same values, written differently
        $this->service()->update($item->id, $this->details($this->category->id, ['description' => ' Diez sillas ', 'notes' => '  ']), null);

        $this->assertSame(1, InventoryMovementModel::query()->where('item_id', $item->id)->count());
    }

    public function test_a_correction_never_touches_the_location_or_the_quantities(): void
    {
        $item = $this->anItem(['quantity' => 3, 'initial_quantity' => 5]);

        $this->service()->update($item->id, $this->details($this->category->id, ['name' => 'Sillas viejas']), null);

        $item->refresh();
        $this->assertSame(3, $item->quantity);
        $this->assertSame(5, $item->initial_quantity);
        $this->assertSame($this->location->id, $item->location_id);
    }

    public function test_a_date_stored_before_is_kept_while_other_fields_change(): void
    {
        // A date a rule would refuse now (a later rule, or a day stored by other means) never blocks the rest
        $item = $this->anItem(['acquired_on' => '2026-06-20']);

        $this->service()->update($item->id, $this->details($this->category->id, ['name' => 'Otro nombre', 'acquiredOn' => '2026-06-20']), null);

        $this->assertSame('Otro nombre', $item->refresh()->name);

        $this->expectException(AcquisitionDateRefusedException::class);

        $this->service()->update($item->id, $this->details($this->category->id, ['acquiredOn' => '2026-06-21']), null);
    }

    public function test_a_replaced_photo_is_deleted_and_the_new_one_kept(): void
    {
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['imagePublicId' => 'inventory/items/2026/06/a.jpg']), null);

        $this->service()->update($item->id, $this->details($this->category->id, ['imagePublicId' => 'inventory/items/2026/06/b.jpg']), null);

        Storage::disk('images')->assertMissing('inventory/items/2026/06/a.jpg');
        Storage::disk('images')->assertExists('inventory/items/2026/06/b.jpg');
        $this->assertSame([
            'image_public_id' => ['from' => 'inventory/items/2026/06/a.jpg', 'to' => 'inventory/items/2026/06/b.jpg'],
        ], InventoryMovementModel::query()->where('type', 'corrected')->sole()->changes);
    }

    public function test_a_removed_photo_is_deleted(): void
    {
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['imagePublicId' => 'inventory/items/2026/06/a.jpg']), null);

        $this->service()->update($item->id, $this->details($this->category->id), null);

        Storage::disk('images')->assertMissing('inventory/items/2026/06/a.jpg');
        $this->assertNull(InventoryItemModel::query()->findOrFail($item->id)->image_public_id);
    }

    public function test_deleting_an_item_takes_its_movements_and_deletes_its_photo(): void
    {
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['imagePublicId' => 'inventory/items/2026/06/a.jpg']), null);
        $this->service()->update($item->id, $this->details($this->category->id, ['name' => 'Otro', 'imagePublicId' => 'inventory/items/2026/06/a.jpg']), null);

        $this->service()->delete($item->id);

        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame(0, InventoryMovementModel::query()->count());
        Storage::disk('images')->assertMissing('inventory/items/2026/06/a.jpg');
    }

    public function test_a_photo_two_items_share_is_deleted_only_when_the_last_one_lets_go(): void
    {
        // Copied by «Código de barras»: the same stored file
        $first = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['imagePublicId' => 'inventory/items/2026/06/a.jpg']), null);
        $second = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['imagePublicId' => 'inventory/items/2026/06/a.jpg']), null);

        $this->service()->delete($first->id);
        Storage::disk('images')->assertExists('inventory/items/2026/06/a.jpg');

        $this->service()->update($second->id, $this->details($this->category->id, ['imagePublicId' => 'inventory/items/2026/06/b.jpg']), null);
        Storage::disk('images')->assertMissing('inventory/items/2026/06/a.jpg');
        Storage::disk('images')->assertExists('inventory/items/2026/06/b.jpg');
    }

    public function test_a_library_image_an_item_lets_go_of_is_never_deleted(): void
    {
        // Chosen from the media library before inventory#24: it belongs to the core's folders
        Storage::disk('images')->put('events/2026/05/cartel.jpg', 'jpeg');
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['imagePublicId' => 'events/2026/05/cartel.jpg']), null);

        $this->service()->update($item->id, $this->details($this->category->id, ['imagePublicId' => 'inventory/items/2026/06/b.jpg']), null);
        $this->service()->delete($item->id);

        Storage::disk('images')->assertExists('events/2026/05/cartel.jpg');
        Storage::disk('images')->assertMissing('inventory/items/2026/06/b.jpg');
    }

    public function test_a_disk_that_fails_never_stops_the_correction_or_the_deletion(): void
    {
        $item = $this->service()->create($this->newItem($this->category->id, $this->location->id, overrides: ['imagePublicId' => 'inventory/items/2026/06/a.jpg']), null);
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')->andThrow(new RuntimeException('The store is down'));
        Storage::set('images', $disk);

        $this->service()->update($item->id, $this->details($this->category->id, ['imagePublicId' => 'inventory/items/2026/06/b.jpg']), null);
        $this->assertSame('inventory/items/2026/06/b.jpg', InventoryItemModel::query()->findOrFail($item->id)->image_public_id);

        $this->service()->delete($item->id);
        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_an_unknown_item_is_reported(): void
    {
        $this->expectException(ItemNotFoundException::class);

        $this->service()->delete('0193b2a4-0000-7000-8000-000000000000');
    }

    private function service(): ItemServiceInterface
    {
        return $this->app->make(ItemServiceInterface::class);
    }
}

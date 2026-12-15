<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Illuminate\Support\Facades\DB;
use Modules\Inventory\Application\DTOs\CountAdjustmentDTO;
use Modules\Inventory\Application\DTOs\RelocationDTO;
use Modules\Inventory\Application\DTOs\RetirementDTO;
use Modules\Inventory\Application\Services\ItemImportServiceInterface;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Exceptions\AcquisitionDateRefusedException;
use Modules\Inventory\Domain\Exceptions\MovementDateRefusedException;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\InventoryWriteLock;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\ClosedWhileWaitingWriteLock;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\WritesImportFiles;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A closing made while a write waits for its lock: the date passed the first check, and is
 * checked again once the lock is granted, so the write is refused and nothing is kept
 */
final class ClosingRaceTest extends ModuleTestCase
{
    use CreatesInventoryItems;
    use WritesImportFiles;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
    }

    public function test_a_movement_is_refused_when_the_inventory_was_closed_while_it_waited(): void
    {
        $store = $this->aLocation('Almacén', 2);
        $item = $this->anItem(['quantity' => 4]);
        $this->app->instance(InventoryWriteLock::class, new ClosedWhileWaitingWriteLock('2026-06-15'));
        $items = app(ItemServiceInterface::class);

        foreach ([
            'retire' => fn () => $items->retire($item->id, new RetirementDTO(1, 'broken', '2026-06-15', null), null),
            'relocate' => fn () => $items->relocate($item->id, new RelocationDTO($store->id, '2026-06-15', null), null),
            'adjust' => fn () => $items->adjustCount($item->id, new CountAdjustmentDTO(5, '2026-06-15', 'Recontadas'), null),
        ] as $name => $call) {
            try {
                $call();
                $this->fail($name.' should be refused');
            } catch (MovementDateRefusedException $refused) {
                $this->assertSame(DateRefusal::Closed, $refused->reason, $name);
            }
        }

        $this->assertSame(0, InventoryMovementModel::query()->count());
        $this->assertSame(4, $item->refresh()->quantity);
    }

    public function test_an_item_added_by_hand_is_refused_when_the_inventory_was_closed_while_it_waited(): void
    {
        $category = $this->aCategory();
        $location = $this->aLocation();
        $this->app->instance(InventoryWriteLock::class, new ClosedWhileWaitingWriteLock('2026-06-15'));

        try {
            app(ItemServiceInterface::class)->create($this->newItem($category->id, $location->id, 2, ['acquiredOn' => '2026-06-15']), null);
            $this->fail('It should be refused');
        } catch (AcquisitionDateRefusedException $refused) {
            $this->assertSame(DateRefusal::Closed, $refused->reason);
        }

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_the_lock_holds_even_before_anything_is_in_the_inventory(): void
    {
        $lock = app(InventoryWriteLock::class);

        DB::transaction(static function () use ($lock): void {
            $lock->forClosing();
            $lock->forWriting();
        });

        // One row, whatever the inventory holds, created by whoever needs it first
        $this->assertSame(1, DB::table('inventory_locks')->count());
    }

    public function test_the_first_import_into_an_empty_inventory_is_refused_when_it_was_closed_while_it_waited(): void
    {
        // Nothing yet: no category, location or item a lock could have been taken on
        $this->assertSame(0, InventoryCategoryModel::query()->count());
        $this->assertSame(0, InventoryLocationModel::query()->count());
        $this->app->instance(InventoryWriteLock::class, new ClosedWhileWaitingWriteLock('2026-06-15'));

        $result = app(ItemImportServiceInterface::class)->import($this->sheet($this->importCsv([$this->importRow()])), null);

        $this->assertFalse($result->imported);
        $this->assertSame(DateRefusal::Closed, $result->preview->importDateRefusal);
        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame(0, InventoryMovementModel::query()->count());
        // The categories and locations it would have created went with it
        $this->assertSame(0, InventoryCategoryModel::query()->count());
        $this->assertSame(0, InventoryLocationModel::query()->count());
    }
}

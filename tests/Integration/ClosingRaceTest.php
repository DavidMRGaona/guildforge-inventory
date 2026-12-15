<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Modules\Inventory\Application\DTOs\CountAdjustmentDTO;
use Modules\Inventory\Application\DTOs\RelocationDTO;
use Modules\Inventory\Application\DTOs\RetirementDTO;
use Modules\Inventory\Application\Services\ItemImportServiceInterface;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Exceptions\AcquisitionDateRefusedException;
use Modules\Inventory\Domain\Exceptions\MovementDateRefusedException;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\InventoryWriteLock;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\ClosedWhileWaitingItemRepository;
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
        $this->app->instance(ItemRepositoryInterface::class, new ClosedWhileWaitingItemRepository('2026-06-15'));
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

    public function test_an_import_is_refused_when_the_inventory_was_closed_while_it_waited(): void
    {
        $this->app->instance(InventoryWriteLock::class, new ClosedWhileWaitingWriteLock('2026-06-15'));

        $result = app(ItemImportServiceInterface::class)->import($this->sheet($this->importCsv([$this->importRow()])), null);

        $this->assertFalse($result->imported);
        $this->assertSame(DateRefusal::Closed, $result->preview->importDateRefusal);
        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame(0, InventoryMovementModel::query()->count());
    }
}

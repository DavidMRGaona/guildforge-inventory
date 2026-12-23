<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\CountAdjustmentDTO;
use Modules\Inventory\Application\DTOs\RelocationDTO;
use Modules\Inventory\Application\DTOs\RetirementDTO;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Enums\MovementRefusal;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\ItemNotFoundException;
use Modules\Inventory\Domain\Exceptions\MovementDateRefusedException;
use Modules\Inventory\Domain\Exceptions\MovementRefusedException;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\VanishingLocationRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Retiring, relocating and adjusting the count: each change of an item's units or location is
 * written with its movement in one transaction, checked again by the service whatever the panel
 * allowed, and the history keeps the names it saw.
 */
final class ItemMovementsTest extends ModuleTestCase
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

        $this->travelTo('2026-06-15 10:00:00');
        $this->category = $this->aCategory();
        $this->location = $this->aLocation();
        $this->actor = UserModel::factory()->create();
    }

    public function test_retiring_some_units_records_them_with_the_reason(): void
    {
        $item = $this->anItem(['quantity' => 4, 'initial_quantity' => 6]);

        $this->service()->retire($item->id, new RetirementDTO(3, 'broken', '2026-06-10', ' Patas rotas '), $this->actor->id);

        $item->refresh();
        $this->assertSame(1, $item->quantity);
        $this->assertSame(6, $item->initial_quantity);

        $movement = InventoryMovementModel::query()->sole();
        $this->assertSame('retired', $movement->type);
        $this->assertSame(-3, $movement->quantity_delta);
        $this->assertSame('broken', $movement->retirement_reason);
        $this->assertSame('2026-06-10', $movement->occurred_on->format('Y-m-d'));
        $this->assertSame('Patas rotas', $movement->note);
        $this->assertSame($this->actor->id, $movement->actor_id);
    }

    public function test_retiring_every_unit_leaves_the_item_retired_never_below_zero(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        $this->service()->retire($item->id, new RetirementDTO(4, 'sold', '2026-06-15', null, everyUnitConfirmed: true), null);

        $this->assertSame(0, $item->refresh()->quantity);
        $this->assertSame(-4, InventoryMovementModel::query()->sole()->quantity_delta);

        $this->assertRefused(MovementRefusal::NothingInForce, fn () => $this->service()->retire($item->id, new RetirementDTO(1, 'sold', '2026-06-15', null), null));
        $this->assertSame(0, $item->refresh()->quantity);
    }

    public function test_retiring_every_unit_needs_it_confirmed_whatever_the_form_offered(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        $this->assertRefused(MovementRefusal::EveryUnitUnconfirmed, fn () => $this->service()->retire($item->id, new RetirementDTO(4, 'sold', '2026-06-15', null), null));
        $this->assertSame(4, $item->refresh()->quantity);

        // The form offered three of four, so it asked for no confirmation; someone retired one meanwhile
        $item->update(['quantity' => 3]);

        $this->assertRefused(MovementRefusal::EveryUnitUnconfirmed, fn () => $this->service()->retire($item->id, new RetirementDTO(3, 'sold', '2026-06-15', null), null));
        $this->assertSame(3, $item->refresh()->quantity);
        $this->assertSame(0, InventoryMovementModel::query()->count());

        $this->service()->retire($item->id, new RetirementDTO(3, 'sold', '2026-06-15', null, everyUnitConfirmed: true), null);

        $this->assertSame(0, $item->refresh()->quantity);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function unitsOutOfRange(): array
    {
        return [
            'none' => [0],
            'negative' => [-1],
            'more than in force' => [5],
        ];
    }

    #[DataProvider('unitsOutOfRange')]
    public function test_retiring_takes_one_unit_at_least_and_never_more_than_in_force(int $units): void
    {
        $item = $this->anItem(['quantity' => 4]);

        $this->assertRefused(MovementRefusal::UnitsOutOfRange, fn () => $this->service()->retire($item->id, new RetirementDTO($units, 'lost', '2026-06-15', null), null));

        $this->assertSame(4, $item->refresh()->quantity);
        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_another_reason_needs_a_note(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        foreach ([null, '', '   '] as $note) {
            $this->assertRefused(MovementRefusal::NoteRequired, fn () => $this->service()->retire($item->id, new RetirementDTO(1, 'other', '2026-06-15', $note), null));
        }

        $this->service()->retire($item->id, new RetirementDTO(1, 'other', '2026-06-15', 'Prestada y no devuelta'), null);

        $this->assertSame('other', InventoryMovementModel::query()->sole()->retirement_reason);
    }

    public function test_an_unknown_reason_is_refused(): void
    {
        $item = $this->anItem();

        $this->expectException(InvalidArgumentException::class);

        $this->service()->retire($item->id, new RetirementDTO(1, 'stolen', '2026-06-15', null), null);
    }

    public function test_a_note_longer_than_the_column_is_refused(): void
    {
        $item = $this->anItem();

        $this->expectException(InvalidArgumentException::class);

        $this->service()->retire($item->id, new RetirementDTO(1, 'lost', '2026-06-15', str_repeat('a', 1001)), null);
    }

    public function test_relocating_moves_every_unit_and_keeps_both_names(): void
    {
        $item = $this->anItem(['quantity' => 4]);
        $store = $this->aLocation('Almacén', 2);

        $this->service()->relocate($item->id, new RelocationDTO($store->id, '2026-06-14', 'Obras en el local'), $this->actor->id);

        $item->refresh();
        $this->assertSame($store->id, $item->location_id);
        $this->assertSame(4, $item->quantity);

        $movement = InventoryMovementModel::query()->sole();
        $this->assertSame('relocated', $movement->type);
        $this->assertNull($movement->quantity_delta);
        $this->assertSame($this->location->id, $movement->from_location_id);
        $this->assertSame($store->id, $movement->to_location_id);
        $this->assertSame('Local', $movement->from_location_name);
        $this->assertSame('Almacén', $movement->to_location_name);
        $this->assertSame('2026-06-14', $movement->occurred_on->format('Y-m-d'));
        $this->assertSame('Obras en el local', $movement->note);
        $this->assertSame($this->actor->id, $movement->actor_id);
    }

    public function test_relocating_to_the_same_location_is_refused(): void
    {
        $item = $this->anItem();

        $this->assertRefused(MovementRefusal::SameLocation, fn () => $this->service()->relocate($item->id, new RelocationDTO($this->location->id, '2026-06-15', null), null));

        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_relocating_to_an_unknown_location_is_refused(): void
    {
        $item = $this->anItem();

        $this->expectException(CatalogueEntryNotFoundException::class);

        $this->service()->relocate($item->id, new RelocationDTO('0193b2a4-0000-7000-8000-000000000000', '2026-06-15', null), null);
    }

    public function test_a_location_deleted_while_relocating_is_reported_not_left_to_the_database(): void
    {
        $item = $this->anItem();
        $store = $this->aLocation('Almacén', 2);
        $this->app->bind(LocationRepositoryInterface::class, VanishingLocationRepository::class);

        try {
            $this->service()->relocate($item->id, new RelocationDTO($store->id, '2026-06-15', null), null);
            $this->fail('An item was moved to a deleted location');
        } catch (CatalogueEntryNotFoundException) {
        }

        $this->assertSame($this->location->id, $item->refresh()->location_id);
        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_adjusting_the_count_records_the_difference_up_and_down(): void
    {
        $item = $this->anItem(['quantity' => 4, 'initial_quantity' => 4]);

        $this->service()->adjustCount($item->id, new CountAdjustmentDTO(6, '2026-06-12', 'Había dos más en el armario'), $this->actor->id);
        $this->service()->adjustCount($item->id, new CountAdjustmentDTO(5, '2026-06-13', 'Una estaba contada dos veces'), null);

        $item->refresh();
        $this->assertSame(5, $item->quantity);
        $this->assertSame(4, $item->initial_quantity);

        $movements = InventoryMovementModel::query()->orderBy('occurred_on')->get();
        $this->assertSame(['count_adjusted', 'count_adjusted'], $movements->pluck('type')->all());
        $this->assertSame([2, -1], $movements->pluck('quantity_delta')->all());
        $this->assertSame(['Había dos más en el armario', 'Una estaba contada dos veces'], $movements->pluck('note')->all());
        $this->assertSame([$this->actor->id, null], $movements->pluck('actor_id')->all());
    }

    public function test_adjusting_to_zero_is_a_retirement_and_is_refused(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        $this->assertRefused(MovementRefusal::CountToZero, fn () => $this->service()->adjustCount($item->id, new CountAdjustmentDTO(0, '2026-06-15', 'No queda ninguna'), null));
        $this->assertRefused(MovementRefusal::CountToZero, fn () => $this->service()->adjustCount($item->id, new CountAdjustmentDTO(-2, '2026-06-15', 'No queda ninguna'), null));

        $this->assertSame(4, $item->refresh()->quantity);
    }

    public function test_adjusting_to_the_same_count_is_refused(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        $this->assertRefused(MovementRefusal::CountUnchanged, fn () => $this->service()->adjustCount($item->id, new CountAdjustmentDTO(4, '2026-06-15', 'Recuento'), null));

        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_adjusting_the_count_needs_a_note(): void
    {
        $item = $this->anItem(['quantity' => 4]);

        $this->assertRefused(MovementRefusal::NoteRequired, fn () => $this->service()->adjustCount($item->id, new CountAdjustmentDTO(3, '2026-06-15', ' '), null));

        $this->assertSame(4, $item->refresh()->quantity);
    }

    public function test_an_item_with_every_unit_retired_is_neither_relocated_nor_counted_again(): void
    {
        $item = $this->anItem(['quantity' => 0, 'initial_quantity' => 2]);
        $store = $this->aLocation('Almacén', 2);

        $this->assertRefused(MovementRefusal::NothingInForce, fn () => $this->service()->relocate($item->id, new RelocationDTO($store->id, '2026-06-15', null), null));
        $this->assertRefused(MovementRefusal::NothingInForce, fn () => $this->service()->adjustCount($item->id, new CountAdjustmentDTO(2, '2026-06-15', 'Aparecieron'), null));

        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function actions(): array
    {
        return [
            'retire' => ['retire'],
            'relocate' => ['relocate'],
            'adjust' => ['adjust'],
        ];
    }

    #[DataProvider('actions')]
    public function test_a_future_date_in_the_display_zone_is_refused(string $action): void
    {
        // 23:30 in UTC is already the 16th in the display zone (Madrid in the tests): the 16th is today
        $this->travelTo(Carbon::parse('2026-06-15 23:30:00', 'UTC'));
        $item = $this->anItem(['quantity' => 4]);

        try {
            $this->act($action, $item, '2026-06-17');
            $this->fail('A future date was accepted');
        } catch (MovementDateRefusedException) {
            // The only reason so far: a future day
        }

        $this->assertSame(0, InventoryMovementModel::query()->count());

        $this->act($action, $item, '2026-06-16');

        $this->assertSame('2026-06-16', InventoryMovementModel::query()->sole()->occurred_on->format('Y-m-d'));
    }

    #[DataProvider('actions')]
    public function test_a_malformed_date_is_refused(string $action): void
    {
        $item = $this->anItem(['quantity' => 4]);

        $this->expectException(InvalidArgumentException::class);

        $this->act($action, $item, '15/06/2026');
    }

    #[DataProvider('actions')]
    public function test_a_movement_that_cannot_be_written_leaves_the_item_unchanged(string $action): void
    {
        $item = $this->anItem(['quantity' => 4]);
        $this->app->instance(MovementRepositoryInterface::class, new class implements MovementRepositoryInterface
        {
            public function record(Movement $movement): void
            {
                throw new RuntimeException('The history could not be written');
            }
        });

        try {
            $this->act($action, $item, '2026-06-15');
            $this->fail('The failure was swallowed');
        } catch (RuntimeException $exception) {
            $this->assertSame('The history could not be written', $exception->getMessage());
        }

        $item->refresh();
        $this->assertSame(4, $item->quantity);
        $this->assertSame($this->location->id, $item->location_id);
    }

    #[DataProvider('actions')]
    public function test_an_unknown_item_is_reported(string $action): void
    {
        $item = $this->anItem();
        $item->delete();

        $this->expectException(ItemNotFoundException::class);

        $this->act($action, $item, '2026-06-15');
    }

    public function test_the_location_names_recorded_survive_renaming_and_deleting_the_locations(): void
    {
        $item = $this->anItem();
        $store = $this->aLocation('Almacén', 2);
        $this->service()->relocate($item->id, new RelocationDTO($store->id, '2026-06-15', null), null);

        $store->update(['name' => 'Trastero']);
        // Nothing is kept in the first location any longer, so it can go
        $this->location->delete();

        $movement = InventoryMovementModel::query()->sole();
        $this->assertNull($movement->from_location_id);
        $this->assertSame('Local', $movement->from_location_name);
        $this->assertSame('Almacén', $movement->to_location_name);
    }

    public function test_a_correction_records_the_category_by_its_name_which_survives_renaming_and_deleting_it(): void
    {
        $item = $this->anItem();
        $books = $this->aCategory('Libros', 2);

        $this->service()->update($item->id, $this->details($books->id), null);

        $books->update(['name' => 'Libros y manuales']);
        // Nothing is filed under the first category any longer, so it can go
        $this->category->delete();

        $this->assertSame(
            ['category' => ['from' => 'Mobiliario', 'to' => 'Libros']],
            InventoryMovementModel::query()->where('type', 'corrected')->sole()->changes,
        );
    }

    private function act(string $action, InventoryItemModel $item, string $occurredOn): void
    {
        match ($action) {
            'retire' => $this->service()->retire($item->id, new RetirementDTO(1, 'lost', $occurredOn, null), null),
            'relocate' => $this->service()->relocate($item->id, new RelocationDTO($this->aLocation('Almacén '.uniqid(), 2)->id, $occurredOn, null), null),
            default => $this->service()->adjustCount($item->id, new CountAdjustmentDTO(7, $occurredOn, 'Recuento'), null),
        };
    }

    /**
     * @param  Closure(): mixed  $attempt
     */
    private function assertRefused(MovementRefusal $reason, Closure $attempt): void
    {
        try {
            $attempt();
            $this->fail('The movement was accepted');
        } catch (MovementRefusedException $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }

    private function service(): ItemServiceInterface
    {
        return $this->app->make(ItemServiceInterface::class);
    }
}

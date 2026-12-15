<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use DateTimeImmutable;
use Modules\Inventory\Application\DTOs\ApprovalDTO;
use Modules\Inventory\Application\DTOs\CountAdjustmentDTO;
use Modules\Inventory\Application\DTOs\RelocationDTO;
use Modules\Inventory\Application\DTOs\RetirementDTO;
use Modules\Inventory\Application\Services\AcquisitionDateRule;
use Modules\Inventory\Application\Services\ClosingServiceInterface;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Application\Services\MovementDateRule;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Exceptions\AcquisitionDateRefusedException;
use Modules\Inventory\Domain\Exceptions\ItemInClosingException;
use Modules\Inventory\Domain\Exceptions\MovementDateRefusedException;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What an approved closing means for the rest of the inventory: no retirement, relocation or
 * count adjustment dated on or before its day, no item added by hand acquired then, and no item
 * that was in a closing deleted. Correcting an item's acquisition date is always allowed.
 */
final class ClosingDateRuleTest extends ModuleTestCase
{
    use CreatesInventoryClosings;
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private InventoryCategoryModel $category;

    private InventoryLocationModel $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
        $this->category = $this->aCategory();
        $this->location = $this->aLocation();
    }

    public function test_a_movement_is_dated_after_the_last_approved_closing(): void
    {
        $rule = app(MovementDateRule::class);
        $this->assertNull($rule->refusal($this->day('2025-12-31')));

        $this->anApprovedClosing('2024-12-31');
        $this->anApprovedClosing('2025-12-31');

        foreach (['2025-12-31', '2025-01-10'] as $day) {
            $this->assertSame(DateRefusal::ApprovedClosing, $rule->refusal($this->day($day)), $day);
        }
        $this->assertNull($rule->refusal($this->day('2026-01-01')));
        $this->assertSame(DateRefusal::Future, $rule->refusal($this->day('2026-06-16')));
        $this->assertSame('2025-12-31', $rule->closedThrough()?->format('Y-m-d'));
    }

    public function test_a_closing_still_waiting_for_approval_restricts_no_date(): void
    {
        $this->aClosing(['closed_on' => '2026-03-31', 'label' => 'Primer trimestre']);

        $this->assertNull(app(MovementDateRule::class)->refusal($this->day('2026-03-01')));
        $this->assertNull(app(MovementDateRule::class)->closedThrough());
    }

    public function test_retiring_relocating_and_adjusting_are_refused_on_or_before_the_approved_closing(): void
    {
        $this->anApprovedClosing('2025-12-31');
        $store = $this->aLocation('Almacén', 2);
        $item = $this->anItem(['quantity' => 4]);
        $items = app(ItemServiceInterface::class);

        $calls = [
            'retire' => fn (string $day) => $items->retire($item->id, new RetirementDTO(1, 'broken', $day, null), null),
            'relocate' => fn (string $day) => $items->relocate($item->id, new RelocationDTO($store->id, $day, null), null),
            'adjust' => fn (string $day) => $items->adjustCount($item->id, new CountAdjustmentDTO(5, $day, 'Recontadas'), null),
        ];

        foreach ($calls as $name => $call) {
            try {
                $call('2025-12-31');
                $this->fail($name.' should be refused');
            } catch (MovementDateRefusedException $refused) {
                $this->assertSame(DateRefusal::ApprovedClosing, $refused->reason, $name);
            }
        }

        $this->assertSame(0, InventoryMovementModel::query()->count());

        foreach ($calls as $call) {
            $call('2026-01-01');
        }

        $this->assertSame(3, InventoryMovementModel::query()->count());
    }

    public function test_an_item_added_by_hand_is_acquired_after_the_approved_closing_or_on_an_unknown_day(): void
    {
        $this->anApprovedClosing('2025-12-31');
        $items = app(ItemServiceInterface::class);

        foreach (['2025-12-31', '2024-05-01'] as $day) {
            try {
                $items->create($this->newItem($this->category->id, $this->location->id, 2, ['acquiredOn' => $day]), null);
                $this->fail('An acquisition on '.$day.' should be refused');
            } catch (AcquisitionDateRefusedException $refused) {
                $this->assertSame(DateRefusal::ApprovedClosing, $refused->reason);
            }
        }

        $this->assertSame(0, InventoryItemModel::query()->count());

        $items->create($this->newItem($this->category->id, $this->location->id, 2, ['acquiredOn' => '2026-01-01']), null);
        $items->create($this->newItem($this->category->id, $this->location->id, 2), null);
        $this->assertSame(2, InventoryItemModel::query()->count());
    }

    public function test_an_item_of_unknown_date_is_added_even_when_today_was_closed_and_approved(): void
    {
        $this->anApprovedClosing('2026-06-15');

        app(ItemServiceInterface::class)->create($this->newItem($this->category->id, $this->location->id), null);

        $movement = InventoryMovementModel::query()->sole();
        $this->assertSame('acquired', $movement->type);
        $this->assertSame('2026-06-15', $movement->occurred_on->format('Y-m-d'));
    }

    public function test_correcting_the_acquisition_date_is_always_allowed_but_never_in_the_future(): void
    {
        $this->anApprovedClosing('2025-12-31');
        $item = $this->anItem(['acquired_on' => '2026-02-01']);
        $items = app(ItemServiceInterface::class);

        $items->update($item->id, $this->details($this->category->id, ['acquiredOn' => '2024-06-01']), null);

        $this->assertSame('2024-06-01', $item->refresh()->acquired_on?->format('Y-m-d'));
        $correction = InventoryMovementModel::query()->sole();
        $this->assertSame('corrected', $correction->type);
        $this->assertSame('2026-06-15', $correction->occurred_on->format('Y-m-d'));

        try {
            $items->update($item->id, $this->details($this->category->id, ['acquiredOn' => '2026-06-16']), null);
            $this->fail('A future acquisition date is refused');
        } catch (AcquisitionDateRefusedException $refused) {
            $this->assertSame(DateRefusal::Future, $refused->reason);
        }

        $rule = app(AcquisitionDateRule::class);
        $this->assertNull($rule->correctionRefusal($this->day('2024-06-01')));
        $this->assertNull($rule->correctionRefusal(null));
        $this->assertSame(DateRefusal::Future, $rule->correctionRefusal($this->day('2026-06-16')));
        $this->assertSame(DateRefusal::ApprovedClosing, $rule->refusal($this->day('2024-06-01')));
        $this->assertNull($rule->refusal(null));
    }

    public function test_an_item_that_was_in_a_closing_is_never_deleted(): void
    {
        $kept = $this->anItem(['name' => 'Sillas']);
        $closing = app(ClosingServiceInterface::class)->close('Ejercicio 2025', '2025-12-31', null);
        $mistake = $this->anItem(['name' => 'Ficha errónea']);
        $items = app(ItemServiceInterface::class);

        $this->assertTrue($items->isInAnyClosing($kept->id));
        $this->assertFalse($items->isInAnyClosing($mistake->id));

        try {
            $items->delete($kept->id);
            $this->fail('An item in a closing is never deleted');
        } catch (ItemInClosingException) {
            // Refused
        }

        $this->assertModelExists($kept);
        $items->delete($mistake->id);
        $this->assertModelMissing($mistake);

        // Reopened, the copy is gone and the item may be deleted again
        app(ClosingServiceInterface::class)->reopen($closing->id);
        $this->assertFalse($items->isInAnyClosing($kept->id));
        $items->delete($kept->id);
        $this->assertModelMissing($kept);
    }

    public function test_an_item_in_an_approved_closing_is_never_deleted_either(): void
    {
        $item = $this->anItem();
        $closings = app(ClosingServiceInterface::class);
        $closing = $closings->close('Ejercicio 2025', '2025-12-31', null);
        $closings->approve($closing->id, new ApprovalDTO('2026-03-01', 'Acta'), null);

        $this->expectException(ItemInClosingException::class);

        app(ItemServiceInterface::class)->delete($item->id);
    }

    public function test_every_refusal_reads_in_both_languages(): void
    {
        foreach (['es', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach (DateRefusal::cases() as $refusal) {
                foreach (['items.validation.acquired_on.', 'items.movements.validation.occurred_on.'] as $prefix) {
                    $key = 'inventory::messages.'.$prefix.$refusal->value;
                    $this->assertNotSame($key, __($key), $locale.': '.$key);
                }
            }

            foreach (ClosingRefusal::cases() as $refusal) {
                $key = 'inventory::messages.closings.refusals.'.$refusal->value;
                $this->assertNotSame($key, __($key), $locale.': '.$key);
            }

            $key = 'inventory::messages.items.delete_in_closing';
            $this->assertNotSame($key, __($key), $locale.': '.$key);
        }
    }

    private function day(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day);
    }
}

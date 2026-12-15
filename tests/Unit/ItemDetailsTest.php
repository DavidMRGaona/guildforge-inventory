<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\Enums\MovementType;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Domain\ValueObjects\Money;
use PHPUnit\Framework\TestCase;

/**
 * An item's details, its quantities and what a correction records
 */
final class ItemDetailsTest extends TestCase
{
    public function test_texts_are_trimmed_and_a_blank_optional_text_is_none(): void
    {
        $details = $this->details(name: "  Sillas\u{00A0}", description: '   ', notes: ' Revisar patas ');

        $this->assertSame('Sillas', $details->name);
        $this->assertNull($details->description);
        $this->assertSame('Revisar patas', $details->notes);
    }

    public function test_a_name_is_required(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->details(name: " \u{2003} ");
    }

    public function test_texts_longer_than_allowed_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->details(name: str_repeat('a', ItemDetails::NAME_MAX_LENGTH + 1));
    }

    public function test_only_the_fields_that_changed_are_reported_before_and_after(): void
    {
        $before = $this->details(unitValue: Money::fromDecimal('10'), acquiredOn: new DateTimeImmutable('2025-03-01 18:30'));
        $after = $this->details(name: 'Sillas de tijera', unitValue: Money::fromDecimal('12.5'), acquiredOn: new DateTimeImmutable('2025-03-01'));

        $this->assertSame([
            'name' => ['from' => 'Sillas', 'to' => 'Sillas de tijera'],
            'unit_value' => ['from' => '10.00', 'to' => '12.50'],
        ], $after->differencesFrom($before));
    }

    public function test_an_item_starts_with_every_unit_it_was_acquired_with(): void
    {
        $item = InventoryItem::acquire('id', $this->details(unitValue: Money::fromDecimal('2.5')), 'location', 4, 'actor');

        $this->assertSame(4, $item->quantity);
        $this->assertSame(4, $item->initialQuantity);
        $this->assertTrue($item->isInForce());
        $this->assertSame('10.00', $item->totalValue()?->toDecimal());
    }

    public function test_an_unvalued_item_has_no_total_value_not_zero(): void
    {
        $item = InventoryItem::restore('id', $this->details(), 'location', 3, 3, null);

        $this->assertNull($item->totalValue());
    }

    public function test_an_item_needs_at_least_one_unit_acquired_and_never_negative_units(): void
    {
        try {
            InventoryItem::acquire('id', $this->details(), 'location', 0, null);
            $this->fail('An item was acquired with no unit');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);

        InventoryItem::restore('id', $this->details(), 'location', -1, 2, null);
    }

    public function test_a_retired_item_is_not_in_force(): void
    {
        $this->assertFalse(InventoryItem::restore('id', $this->details(), 'location', 0, 2, null)->isInForce());
    }

    public function test_a_change_of_the_condition_alone_is_a_condition_change(): void
    {
        $movement = Movement::revision('m', 'i', ['condition' => ['from' => 'good', 'to' => 'worn']], new DateTimeImmutable('2026-01-02'), null);

        $this->assertSame(MovementType::ConditionChanged, $movement->type);
    }

    public function test_the_condition_and_anything_else_is_one_correction(): void
    {
        $changes = [
            'condition' => ['from' => 'good', 'to' => 'worn'],
            'notes' => ['from' => null, 'to' => 'Rota una pata'],
        ];

        $movement = Movement::revision('m', 'i', $changes, new DateTimeImmutable('2026-01-02'), null);

        $this->assertSame(MovementType::Corrected, $movement->type);
        $this->assertSame($changes, $movement->changes);
    }

    private function details(
        string $name = 'Sillas',
        ?string $description = null,
        ?string $notes = null,
        ?Money $unitValue = null,
        ?DateTimeImmutable $acquiredOn = null,
    ): ItemDetails {
        return new ItemDetails(
            name: $name,
            description: $description,
            categoryId: 'category',
            condition: ItemCondition::Good,
            acquisitionType: AcquisitionType::Purchase,
            acquiredOn: $acquiredOn,
            unitValue: $unitValue,
            voucherReference: null,
            bookValue: null,
            encumbrances: null,
            notes: $notes,
            imagePublicId: null,
        );
    }
}

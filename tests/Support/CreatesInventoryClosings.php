<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;

/**
 * Closings and movements for the tests, written straight to the tables
 */
trait CreatesInventoryClosings
{
    /**
     * A closing not approved yet
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function aClosing(array $attributes = []): InventoryClosingModel
    {
        return InventoryClosingModel::query()->create([
            'label' => 'Ejercicio 2025',
            'closed_on' => '2025-12-31',
            'status' => 'closed',
            'items_count' => 0,
            'units_count' => 0,
            'total_value_cents' => 0,
            'unvalued_count' => 0,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function anApprovedClosing(string $closedOn = '2025-12-31', array $attributes = []): InventoryClosingModel
    {
        return $this->aClosing([
            'label' => 'Ejercicio '.substr($closedOn, 0, 4),
            'closed_on' => $closedOn,
            'status' => 'approved',
            'approved_on' => $closedOn,
            'approval_reference' => 'Acta de la asamblea ordinaria',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function aMovement(InventoryItemModel $item, string $type, string $occurredOn, array $attributes = []): InventoryMovementModel
    {
        return InventoryMovementModel::query()->create([
            'item_id' => $item->id,
            'type' => $type,
            'occurred_on' => $occurredOn,
            ...$attributes,
        ]);
    }
}

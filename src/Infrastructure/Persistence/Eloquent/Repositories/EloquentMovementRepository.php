<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories;

use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;

final readonly class EloquentMovementRepository implements MovementRepositoryInterface
{
    public function record(Movement $movement): void
    {
        (new InventoryMovementModel)
            ->forceFill(['id' => $movement->id])
            ->fill([
                'item_id' => $movement->itemId,
                'type' => $movement->type->value,
                'quantity_delta' => $movement->quantityDelta,
                'retirement_reason' => $movement->retirementReason?->value,
                'from_location_id' => $movement->fromLocationId,
                'to_location_id' => $movement->toLocationId,
                'from_location_name' => $movement->fromLocationName,
                'to_location_name' => $movement->toLocationName,
                'changes' => $movement->changes,
                'occurred_on' => $movement->occurredOn->format('Y-m-d'),
                'note' => $movement->note,
                'actor_id' => $movement->actorId,
            ])
            ->save();
    }
}

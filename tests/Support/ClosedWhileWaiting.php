<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

/**
 * The closing someone else made meanwhile, written once whatever asks for it
 */
final class ClosedWhileWaiting
{
    public static function close(string $closedOn): void
    {
        InventoryClosingModel::query()->firstOrCreate(['label' => 'Cerrado mientras tanto'], [
            'closed_on' => $closedOn,
            'status' => 'closed',
            'items_count' => 0,
            'units_count' => 0,
            'total_value_cents' => 0,
            'unvalued_count' => 0,
        ]);
    }
}

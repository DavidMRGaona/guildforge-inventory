<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A movement as stored: only added, never updated
 *
 * @property string $id
 * @property string $item_id
 * @property string $type
 * @property int|null $quantity_delta
 * @property string|null $retirement_reason
 * @property string|null $from_location_id
 * @property string|null $to_location_id
 * @property array<string, array{from: string|null, to: string|null}>|null $changes
 * @property Carbon $occurred_on
 * @property string|null $note
 * @property string|null $actor_id
 * @property Carbon|null $created_at
 */
final class InventoryMovementModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    public const UPDATED_AT = null;

    protected $table = 'inventory_movements';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'item_id',
        'type',
        'quantity_delta',
        'retirement_reason',
        'from_location_id',
        'to_location_id',
        'changes',
        'occurred_on',
        'note',
        'actor_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_delta' => 'integer',
            'changes' => 'array',
            'occurred_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<InventoryItemModel, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItemModel::class, 'item_id');
    }
}

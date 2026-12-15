<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An item as a closing copied it: only added with its closing, never updated
 *
 * @property string $id
 * @property string $closing_id
 * @property string|null $item_id
 * @property string $name
 * @property string|null $description
 * @property string $category_name
 * @property string $location_name
 * @property int $quantity
 * @property string $condition
 * @property string $acquisition_type
 * @property Carbon|null $acquired_on
 * @property string|null $unit_value
 * @property int|null $total_value_cents
 * @property string|null $voucher_reference
 * @property string|null $book_value
 * @property string|null $encumbrances
 */
final class InventoryClosingItemModel extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'inventory_closing_items';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'closing_id',
        'item_id',
        'name',
        'description',
        'category_name',
        'location_name',
        'quantity',
        'condition',
        'acquisition_type',
        'acquired_on',
        'unit_value',
        'total_value_cents',
        'voucher_reference',
        'book_value',
        'encumbrances',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            // A calendar day: it keeps its day whatever the zones
            'acquired_on' => 'date',
            'unit_value' => 'decimal:2',
            'total_value_cents' => 'integer',
            'book_value' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<InventoryClosingModel, $this>
     */
    public function closing(): BelongsTo
    {
        return $this->belongsTo(InventoryClosingModel::class, 'closing_id');
    }
}

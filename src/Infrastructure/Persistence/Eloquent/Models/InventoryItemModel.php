<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An item as stored. Written only through ItemServiceInterface, so every change leaves its
 * movement; the panel reads it.
 *
 * @property string $id
 * @property string $name
 * @property string|null $description
 * @property string|null $barcode
 * @property string $category_id
 * @property string $location_id
 * @property int $quantity
 * @property int $initial_quantity
 * @property string $condition
 * @property string $acquisition_type
 * @property Carbon|null $acquired_on
 * @property string|null $unit_value
 * @property string|null $voucher_reference
 * @property string|null $book_value
 * @property string|null $encumbrances
 * @property string|null $notes
 * @property string|null $image_public_id
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read InventoryCategoryModel|null $category
 * @property-read InventoryLocationModel|null $location
 */
final class InventoryItemModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    protected $table = 'inventory_items';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'description',
        'barcode',
        'category_id',
        'location_id',
        'quantity',
        'initial_quantity',
        'condition',
        'acquisition_type',
        'acquired_on',
        'unit_value',
        'voucher_reference',
        'book_value',
        'encumbrances',
        'notes',
        'image_public_id',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'initial_quantity' => 'integer',
            // A calendar day: it keeps its day whatever the zones
            'acquired_on' => 'date',
            'unit_value' => 'decimal:2',
            'book_value' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<InventoryCategoryModel, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategoryModel::class, 'category_id');
    }

    /**
     * @return BelongsTo<InventoryLocationModel, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocationModel::class, 'location_id');
    }

    /**
     * @return HasMany<InventoryMovementModel, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovementModel::class, 'item_id');
    }

    /**
     * What the closings copied of it: an item with any is never deleted
     *
     * @return HasMany<InventoryClosingItemModel, $this>
     */
    public function closingCopies(): HasMany
    {
        return $this->hasMany(InventoryClosingItemModel::class, 'item_id');
    }

    /**
     * Items with any unit in force
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInForce(Builder $query): Builder
    {
        return $query->where('quantity', '>', 0);
    }

    /**
     * Items with every unit retired
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeRetired(Builder $query): Builder
    {
        return $query->where('quantity', 0);
    }
}

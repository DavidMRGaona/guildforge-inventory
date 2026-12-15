<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Inventory\Domain\Enums\ClosingStatus;

/**
 * A closing as stored. Written only through ClosingServiceInterface; the panel reads it.
 *
 * @property string $id
 * @property string $label
 * @property Carbon $closed_on
 * @property string $status
 * @property bool|null $unapproved
 * @property Carbon|null $approved_on
 * @property string|null $approval_reference
 * @property string|null $closed_by
 * @property string|null $approved_by
 * @property int $items_count
 * @property int $units_count
 * @property int $total_value_cents
 * @property int $unvalued_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UserModel|null $closer
 * @property-read UserModel|null $approver
 */
final class InventoryClosingModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    protected $table = 'inventory_closings';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'label',
        'closed_on',
        'status',
        'approved_on',
        'approval_reference',
        'closed_by',
        'approved_by',
        'items_count',
        'units_count',
        'total_value_cents',
        'unvalued_count',
    ];

    protected static function booted(): void
    {
        // The mark its unique index reads: one closing waiting for approval at most
        self::saving(static function (self $closing): void {
            $closing->unapproved = $closing->status === ClosingStatus::Closed->value ? true : null;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Calendar days: they keep their day whatever the zones
            'closed_on' => 'date',
            'approved_on' => 'date',
            'unapproved' => 'boolean',
            'items_count' => 'integer',
            'units_count' => 'integer',
            'total_value_cents' => 'integer',
            'unvalued_count' => 'integer',
        ];
    }

    /**
     * @return HasMany<InventoryClosingItemModel, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryClosingItemModel::class, 'closing_id');
    }

    /**
     * Who closed it, read when shown, deactivated accounts included
     *
     * @return BelongsTo<UserModel, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'closed_by')->withTrashed();
    }

    /**
     * Who recorded the approval, read when shown, deactivated accounts included
     *
     * @return BelongsTo<UserModel, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'approved_by')->withTrashed();
    }

    public function isApproved(): bool
    {
        return $this->status === ClosingStatus::Approved->value;
    }
}

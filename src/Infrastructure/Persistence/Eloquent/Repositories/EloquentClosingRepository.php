<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Domain\Entities\Closing;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Enums\ClosingStatus;
use Modules\Inventory\Domain\Exceptions\ClosingRefusedException;
use Modules\Inventory\Domain\Repositories\ClosingRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CentsSum;
use Modules\Inventory\Domain\ValueObjects\ClosedItem;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

final readonly class EloquentClosingRepository implements ClosingRepositoryInterface
{
    /** Rows of the copy written per statement: well under PostgreSQL's limit of bound values */
    private const int CHUNK = 500;

    public function find(string $id): ?Closing
    {
        $model = InventoryClosingModel::query()->find($id);

        return $model instanceof InventoryClosingModel ? $this->toEntity($model) : null;
    }

    public function findForUpdate(string $id): ?Closing
    {
        $model = InventoryClosingModel::query()->lockForUpdate()->find($id);

        return $model instanceof InventoryClosingModel ? $this->toEntity($model) : null;
    }

    /**
     * The unique indexes on the label and on the mark of the closing waiting for approval stop
     * one written meanwhile; it is reported as the service would have, never as a database error
     *
     * @param  list<ClosedItem>  $items
     *
     * @throws ClosingRefusedException
     */
    public function add(Closing $closing, array $items): void
    {
        try {
            // In a savepoint, so the refused write never aborts a surrounding transaction (PostgreSQL)
            DB::transaction(function () use ($closing, $items): void {
                (new InventoryClosingModel)->forceFill(['id' => $closing->id])->fill([
                    'label' => $closing->label,
                    'closed_on' => $closing->closedOn->format('Y-m-d'),
                    'status' => $closing->status->value,
                    'closed_by' => $closing->closedBy,
                    'items_count' => $closing->itemsCount,
                    'units_count' => $closing->unitsCount,
                    'total_value_cents' => $closing->totalValue->cents,
                    'unvalued_count' => $closing->unvaluedCount,
                ])->save();

                foreach (array_chunk($items, self::CHUNK) as $chunk) {
                    InventoryClosingItemModel::query()->insert(array_map(
                        static fn (ClosedItem $item): array => self::row($closing->id, $item),
                        $chunk,
                    ));
                }
            });
        } catch (QueryException $e) {
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }

            throw ClosingRefusedException::because($this->anyUnapproved() ? ClosingRefusal::AnotherUnapproved : ClosingRefusal::LabelTaken);
        }
    }

    public function save(Closing $closing): void
    {
        InventoryClosingModel::query()->findOrFail($closing->id)->fill([
            'status' => $closing->status->value,
            'approved_on' => $closing->approvedOn?->format('Y-m-d'),
            'approval_reference' => $closing->approvalReference,
            'approved_by' => $closing->approvedBy,
        ])->save();
    }

    public function delete(string $id): void
    {
        // The copy goes with it (cascade)
        InventoryClosingModel::query()->whereKey($id)->delete();
    }

    public function lastApprovedClosedOn(): ?DateTimeImmutable
    {
        $closing = InventoryClosingModel::query()
            ->where('status', ClosingStatus::Approved->value)
            ->orderByDesc('closed_on')
            ->first();

        return $closing instanceof InventoryClosingModel ? $this->day($closing->closed_on) : null;
    }

    public function lastClosedOn(): ?DateTimeImmutable
    {
        $closing = InventoryClosingModel::query()->orderByDesc('closed_on')->first();

        return $closing instanceof InventoryClosingModel ? $this->day($closing->closed_on) : null;
    }

    public function anyUnapproved(): bool
    {
        return InventoryClosingModel::query()->where('status', ClosingStatus::Closed->value)->exists();
    }

    /**
     * Compared in PHP: lower() in SQLite only folds ASCII, and there is one closing a year
     */
    public function labelTaken(string $label): bool
    {
        $key = Closing::labelKey($label);

        return InventoryClosingModel::query()
            ->pluck('label')
            ->contains(static fn (string $other): bool => Closing::labelKey($other) === $key);
    }

    public function anyHolds(string $itemId): bool
    {
        return InventoryClosingItemModel::query()->where('item_id', $itemId)->exists();
    }

    /**
     * @return array<string, int|string|null>
     */
    private static function row(string $closingId, ClosedItem $item): array
    {
        return [
            'id' => Str::uuid7()->toString(),
            'closing_id' => $closingId,
            'item_id' => $item->itemId,
            'name' => $item->name,
            'description' => $item->description,
            'category_name' => $item->categoryName,
            'location_name' => $item->locationName,
            'quantity' => $item->quantity,
            'condition' => $item->condition,
            'acquisition_type' => $item->acquisitionType,
            'acquired_on' => $item->acquiredOn?->format('Y-m-d'),
            'unit_value' => $item->unitValue?->toDecimal(),
            // Through CentsSum, as the closing's total: a copy may be worth more than an item may now
            'total_value_cents' => $item->unitValue instanceof Money ? CentsSum::product($item->unitValue->cents, $item->quantity)->cents : null,
            'voucher_reference' => $item->voucherReference,
            'book_value' => $item->bookValue?->toDecimal(),
            'encumbrances' => $item->encumbrances,
        ];
    }

    /**
     * PostgreSQL names it (23505); SQLite answers every constraint with 23000 and says which in
     * the message
     */
    private function isUniqueViolation(QueryException $e): bool
    {
        return (string) $e->getCode() === '23505' || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }

    private function day(?DateTimeInterface $day): ?DateTimeImmutable
    {
        return $day instanceof DateTimeInterface ? new DateTimeImmutable($day->format('Y-m-d')) : null;
    }

    private function toEntity(InventoryClosingModel $model): Closing
    {
        return Closing::restore(
            id: $model->id,
            label: $model->label,
            closedOn: new DateTimeImmutable($model->closed_on->format('Y-m-d')),
            status: ClosingStatus::from($model->status),
            approvedOn: $this->day($model->approved_on),
            approvalReference: $model->approval_reference,
            closedBy: $model->closed_by,
            approvedBy: $model->approved_by,
            itemsCount: $model->items_count,
            unitsCount: $model->units_count,
            totalValue: Money::fromCents($model->total_value_cents),
            unvaluedCount: $model->unvalued_count,
        );
    }
}

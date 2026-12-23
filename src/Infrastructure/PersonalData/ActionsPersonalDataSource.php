<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use Illuminate\Support\Collection;
use Modules\Inventory\Domain\Enums\MovementType;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;

/**
 * What an account did in the inventory (inventory#32): the goods it added, the movements it
 * recorded and the closings it made or marked as approved. Only the account's id is kept, next to
 * what it did, so erasing changes nothing here: the core anonymizes the account and the history of
 * the goods, which the association has to keep, stays.
 *
 * The notes and the changes of a movement are never handed over: they are free text about the
 * goods that may speak of somebody else.
 */
final readonly class ActionsPersonalDataSource implements PersonalDataSourceInterface
{
    public const string KEY = 'inventory.actions';

    private const string PREFIX = 'inventory::personal_data.actions.';

    public function __construct(
        private TimezoneServiceInterface $timezone,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __(self::PREFIX.'label');
    }

    public function describe(): array
    {
        return [new PersonalDataCategoryDTO(
            __(self::PREFIX.'category'),
            __(self::PREFIX.'purpose'),
            PersonalDataLegalBasis::LegitimateInterests,
        )];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        if (! $subject->isAccount()) {
            return PersonalDataExportDTO::nothing();
        }

        $userId = (string) $subject->userId();
        $items = InventoryItemModel::query()->where('created_by', $userId)->orderBy('created_at')->orderBy('id')->get();
        $movements = InventoryMovementModel::query()->where('actor_id', $userId)->orderBy('occurred_on')->orderBy('created_at')->orderBy('id')->get();
        $closings = InventoryClosingModel::query()
            ->where(static fn ($query) => $query->where('closed_by', $userId)->orWhere('approved_by', $userId))
            ->orderBy('closed_on')
            ->orderBy('id')
            ->get();

        if ($items->isEmpty() && $movements->isEmpty() && $closings->isEmpty()) {
            return PersonalDataExportDTO::nothing();
        }

        /** @var Collection<string, string> $names */
        $names = InventoryItemModel::query()->whereKey($movements->pluck('item_id')->unique()->all())->pluck('name', 'id');
        $data = ['items_registered' => [], 'movements' => [], 'closings' => []];
        $records = [];

        foreach ($items as $item) {
            $data['items_registered'][] = [
                'item_id' => $item->id,
                'item_name' => $item->name,
                'registered_at' => $this->timezone->iso($item->created_at),
            ];
            $records[] = $this->itemRecord(
                __(self::PREFIX.'item_registered'),
                $item->name,
                $item->created_at === null ? '' : $this->timezone->format($item->created_at, 'd/m/Y'),
            );
        }

        $registered = $items->pluck('id')->flip();

        foreach ($movements as $movement) {
            $name = (string) $names->get($movement->item_id);
            $data['movements'][] = [
                'item_id' => $movement->item_id,
                'item_name' => $name,
                'type' => $movement->type,
                'occurred_on' => $movement->occurred_on->format('Y-m-d'),
            ];

            // Adding a good also opens its history: it is told once
            $opening = in_array($movement->type, [MovementType::Acquired->value, MovementType::Imported->value], true);

            if (! $opening || ! $registered->has($movement->item_id)) {
                $records[] = $this->itemRecord(
                    __('inventory::messages.items.movements.types.'.$movement->type),
                    $name,
                    $movement->occurred_on->format('d/m/Y'),
                );
            }
        }

        foreach ($closings as $closing) {
            if ($closing->closed_by === $userId) {
                $data['closings'][] = ['label' => $closing->label, 'closed_on' => $closing->closed_on->format('Y-m-d'), 'action' => 'closed'];
                $records[] = $this->closingRecord('closing_made', $closing->label, 'closed_on', $closing->closed_on->format('d/m/Y'));
            }

            if ($closing->approved_by === $userId) {
                $data['closings'][] = [
                    'label' => $closing->label,
                    'closed_on' => $closing->closed_on->format('Y-m-d'),
                    'action' => 'approved',
                    'approved_on' => $closing->approved_on?->format('Y-m-d'),
                ];
                $records[] = $this->closingRecord('closing_approved', $closing->label, 'approved_on', (string) $closing->approved_on?->format('d/m/Y'));
            }
        }

        return new PersonalDataExportDTO($data, $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        if (! $subject->isAccount() || ! $this->holdsSomethingOf((string) $subject->userId())) {
            return PersonalDataErasureDTO::erased();
        }

        return PersonalDataErasureDTO::anonymized();
    }

    private function holdsSomethingOf(string $userId): bool
    {
        return InventoryItemModel::query()->where('created_by', $userId)->exists()
            || InventoryMovementModel::query()->where('actor_id', $userId)->exists()
            || InventoryClosingModel::query()->where('closed_by', $userId)->orWhere('approved_by', $userId)->exists();
    }

    private function itemRecord(string $title, string $item, string $date): PersonalDataRecordDTO
    {
        return new PersonalDataRecordDTO($title, [
            __(self::PREFIX.'fields.item') => $item,
            __(self::PREFIX.'fields.date') => $date,
        ]);
    }

    private function closingRecord(string $title, string $label, string $dateField, string $date): PersonalDataRecordDTO
    {
        return new PersonalDataRecordDTO(__(self::PREFIX.$title), [
            __(self::PREFIX.'fields.closing') => $label,
            __(self::PREFIX.'fields.'.$dateField) => $date,
        ]);
    }
}

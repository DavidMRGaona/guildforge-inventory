<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Profiles\PublicName;
use DateTimeImmutable;
use Illuminate\Support\Str;
use Modules\Inventory\Domain\Enums\MovementType;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;

/**
 * How an item's history reads in «Ver historial»: newest first, each movement with its date, what
 * it was, what it changed and who recorded it. It shows what was recorded (names of locations and
 * categories as they were called then), never what they are called now. Who recorded it is read
 * when shown, deactivated accounts included: the public name, never the account name, except
 * for an anonymized account, whose name is the anonymized one the core leaves.
 */
final class ItemHistory
{
    /** Longer texts are cut in the history; the item keeps them whole */
    private const int TEXT_LIMIT = 120;

    /** Corrected fields, by the key the movement stores them under, and the label they are shown with */
    private const array FIELD_LABELS = [
        'name' => 'name',
        'description' => 'description',
        'barcode' => 'barcode',
        'category' => 'category',
        'condition' => 'condition',
        'acquisition_type' => 'acquisition_type',
        'acquired_on' => 'acquired_on',
        'unit_value' => 'unit_value',
        'voucher_reference' => 'voucher_reference',
        'book_value' => 'book_value',
        'encumbrances' => 'encumbrances',
        'notes' => 'notes',
        'image_public_id' => 'image',
    ];

    /**
     * @return list<array{date: string, type: string, lines: list<string>, note: string|null, author: string, recordedAt: string|null}>
     */
    public static function entries(InventoryItemModel $item): array
    {
        $timezones = app(TimezoneServiceInterface::class);

        return array_values(InventoryMovementModel::query()
            ->where('item_id', $item->id)
            ->with('actor')
            ->orderByDesc('occurred_on')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (InventoryMovementModel $movement): array => [
                'date' => $movement->occurred_on->format('d/m/Y'),
                'type' => self::type($movement->type),
                'lines' => self::lines($movement),
                'note' => $movement->note,
                'author' => self::author($movement),
                'recordedAt' => $movement->created_at === null ? null : $timezones->format($movement->created_at),
            ])
            ->all());
    }

    private static function type(string $type): string
    {
        $case = MovementType::tryFrom($type);

        return $case === null ? $type : self::text('types.'.$case->value);
    }

    /**
     * @return list<string>
     */
    private static function lines(InventoryMovementModel $movement): array
    {
        return match (MovementType::tryFrom($movement->type)) {
            MovementType::Acquired, MovementType::Imported, MovementType::CountAdjusted => self::units($movement),
            MovementType::Retired => [
                ...self::units($movement),
                self::text('details.reason', ['reason' => ItemTexts::retirementReason($movement->retirement_reason)]),
            ],
            MovementType::Relocated => [self::text('details.relocated', [
                'from' => $movement->from_location_name ?? self::text('details.unknown_location'),
                'to' => $movement->to_location_name ?? self::text('details.unknown_location'),
            ])],
            MovementType::Corrected, MovementType::ConditionChanged => self::changes($movement->changes ?? []),
            null => [],
        };
    }

    /**
     * «Unidades: +4», «Unidades: −2»
     *
     * @return list<string>
     */
    private static function units(InventoryMovementModel $movement): array
    {
        $delta = $movement->quantity_delta;

        if ($delta === null) {
            return [];
        }

        return [self::text('details.units', ['delta' => $delta > 0 ? '+'.$delta : '−'.abs($delta)])];
    }

    /**
     * One line per corrected field: «Valor por unidad: 10,00 € → 12,50 €»
     *
     * @param  array<string, array{from: string|null, to: string|null}>  $changes
     * @return list<string>
     */
    private static function changes(array $changes): array
    {
        $lines = [];

        foreach ($changes as $field => $change) {
            $label = isset(self::FIELD_LABELS[$field])
                ? (string) __('inventory::messages.items.fields.'.self::FIELD_LABELS[$field])
                : $field;

            if ($field === 'image_public_id') {
                $lines[] = self::text('details.image.'.match (true) {
                    $change['from'] === null => 'added',
                    $change['to'] === null => 'removed',
                    default => 'replaced',
                }, ['field' => $label]);

                continue;
            }

            $lines[] = self::text('details.change', [
                'field' => $label,
                'from' => self::value($field, $change['from']),
                'to' => self::value($field, $change['to']),
            ]);
        }

        return $lines;
    }

    /**
     * A stored value as people read it: choices by their name, amounts in euros, days as d/m/Y
     */
    private static function value(string $field, ?string $value): string
    {
        return match ($field) {
            'condition' => $value === null ? self::text('details.empty') : ItemTexts::condition($value),
            'acquisition_type' => $value === null ? self::text('details.empty') : ItemTexts::acquisitionType($value),
            'unit_value' => ItemTexts::storedMoney($value),
            'book_value' => $value === null ? self::text('details.empty') : ItemTexts::storedMoney($value),
            'acquired_on' => self::day($value),
            default => $value === null || $value === '' ? self::text('details.empty') : Str::limit($value, self::TEXT_LIMIT),
        };
    }

    private static function day(?string $value): string
    {
        $day = $value === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $day instanceof DateTimeImmutable ? $day->format('d/m/Y') : (string) __('inventory::messages.items.unknown_date');
    }

    /**
     * «Anotado por Ana»; never the account name, which only the account and the board's user
     * pages may show
     */
    private static function author(InventoryMovementModel $movement): string
    {
        $account = $movement->actor;

        if ($account === null) {
            return self::text('history.no_author');
        }

        if ($account->anonymized_at !== null) {
            return self::text('history.by', ['name' => (string) $account->name]);
        }

        return PublicName::isMissing($account->display_name)
            ? self::text('history.by_nameless')
            : self::text('history.by', ['name' => (string) $account->display_name]);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('inventory::messages.items.movements.'.$key, $replace);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use DateTimeImmutable;
use Modules\Inventory\Application\DTOs\InventoryTotalsDTO;
use Modules\Inventory\Application\Services\MovementDateRule;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\Enums\RetirementReason;
use Modules\Inventory\Domain\ValueObjects\CentsSum;
use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * How items read in the panel: the names of their choices, amounts in euros and the totals
 * shown above the list
 */
final class ItemTexts
{
    /**
     * @return array<string, string>
     */
    public static function conditions(): array
    {
        $options = [];

        foreach (ItemCondition::cases() as $condition) {
            $options[$condition->value] = self::text('conditions.'.$condition->value);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function acquisitionTypes(): array
    {
        $options = [];

        foreach (AcquisitionType::cases() as $type) {
            $options[$type->value] = self::text('acquisition_types.'.$type->value);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function retirementReasons(): array
    {
        $options = [];

        foreach (RetirementReason::cases() as $reason) {
            $options[$reason->value] = self::text('movements.reasons.'.$reason->value);
        }

        return $options;
    }

    public static function retirementReason(mixed $value): string
    {
        return is_string($value) ? (self::retirementReasons()[$value] ?? $value) : '';
    }

    public static function condition(mixed $value): string
    {
        return is_string($value) ? (self::conditions()[$value] ?? $value) : '';
    }

    public static function acquisitionType(mixed $value): string
    {
        return is_string($value) ? (self::acquisitionTypes()[$value] ?? $value) : '';
    }

    /**
     * «1.234,50 €»
     */
    public static function money(Money $amount): string
    {
        return self::text('money', [
            'amount' => $amount->format(self::text('money_decimal'), self::text('money_thousands')),
        ]);
    }

    /**
     * A total in cents, «1.234,50 €», or «Fuera de rango» past what an integer holds
     */
    public static function sum(CentsSum $sum): string
    {
        $money = $sum->money();

        return $money instanceof Money ? self::money($money) : self::outOfRange();
    }

    /**
     * Why a unit value is refused for that many units: the most each may be worth, and the most
     * an item may be worth (Money::MAX_CENTS)
     */
    public static function unitValueTooHigh(int $units): string
    {
        return trans_choice('inventory::messages.items.validation.unit_value_too_high', $units, [
            'units' => self::count($units),
            'max' => self::money(Money::largestFitting(max(1, $units))),
            'total' => self::money(Money::fromCents(Money::MAX_CENTS)),
        ]);
    }

    /**
     * Why a count is refused at that unit value: the most units an item worth that much may hold
     */
    public static function quantityTooHigh(Money $unitValue): string
    {
        return self::text('movements.validation.quantity_too_high', [
            'value' => self::money($unitValue),
            'max' => self::count(InventoryItem::maxUnitsFor($unitValue)),
            'total' => self::money(Money::fromCents(Money::MAX_CENTS)),
        ]);
    }

    /**
     * A number of units with the thousands separator of the language shown, «100.000»
     */
    public static function count(int $units): string
    {
        return number_format($units, 0, '', self::text('money_thousands'));
    }

    /**
     * What a total past what an integer of cents holds reads as: told, never cut
     */
    public static function outOfRange(): string
    {
        return (string) __('inventory::messages.export.out_of_range');
    }

    /**
     * An amount as stored ("1234.50"), «Sin valorar» when there is none, or «Importe no válido»
     * for one written around the module that cannot be read (a sign, more decimals)
     */
    public static function storedMoney(mixed $stored): string
    {
        if (! is_string($stored) || $stored === '') {
            return self::text('unvalued');
        }

        return Money::isDecimal($stored) ? self::money(Money::fromDecimal($stored)) : self::invalidAmount();
    }

    /**
     * What a stored amount that cannot be read shows: never an error page
     */
    public static function invalidAmount(): string
    {
        return self::text('invalid_amount');
    }

    /**
     * «12 bienes · 34 unidades · Valor: 1.234,50 € · 3 sin valorar». The value sums only the valued
     * items and is left out when there is none; unvalued items are told apart, never counted as 0 €
     */
    public static function totals(InventoryTotalsDTO $totals): string
    {
        $parts = [
            trans_choice('inventory::messages.items.totals.items', $totals->items, ['count' => $totals->items]),
            trans_choice('inventory::messages.items.totals.units', $totals->units, ['count' => $totals->units]),
        ];

        if ($totals->valued() > 0) {
            $parts[] = self::text('totals.value', ['value' => $totals->value instanceof Money ? self::money($totals->value) : self::outOfRange()]);
        }

        if ($totals->unvalued > 0) {
            $parts[] = trans_choice('inventory::messages.items.totals.unvalued', $totals->unvalued, ['count' => $totals->unvalued]);
        }

        return implode(' · ', $parts);
    }

    /**
     * Why a date is refused, as a field or a notice says it: the acquisition date of an item
     * (`validation.acquired_on`) or the day of a movement (`movements.validation.occurred_on`).
     * A day refused by a closing names that closing's day.
     */
    public static function dateRefusal(string $group, DateRefusal $refusal): string
    {
        $closedThrough = $refusal === DateRefusal::Closed ? app(MovementDateRule::class)->closedThrough() : null;

        return self::text($group.'.'.$refusal->value, [
            'date' => $closedThrough instanceof DateTimeImmutable ? $closedThrough->format('d/m/Y') : '',
        ]);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('inventory::messages.items.'.$key, $replace);
    }
}

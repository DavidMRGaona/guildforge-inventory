<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use App\Domain\Profiles\PublicName;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeInterface;
use Modules\Inventory\Application\DTOs\InventoryTotalsDTO;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Enums\ClosingStatus;
use Modules\Inventory\Domain\ValueObjects\CentsSum;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

/**
 * How closings read in the panel: their status, who closed and approved them, why one is
 * refused and their copy of the items, grouped by category with subtotals
 */
final class ClosingTexts
{
    /** Names of items a warning of the preview lists before «y N más» */
    public const int WARNING_NAMES = 10;

    public static function status(mixed $value): string
    {
        $status = is_string($value) ? ClosingStatus::tryFrom($value) : null;

        return $status === null ? (is_string($value) ? $value : '') : self::text('statuses.'.$status->value);
    }

    public static function statusColor(mixed $value): string
    {
        return $value === ClosingStatus::Approved->value ? 'success' : 'warning';
    }

    /**
     * Why closing, reopening or approving is refused. Days are named where it helps: the last
     * approved closing's, or the closing's own.
     */
    public static function refusal(ClosingRefusal $refusal, ?DateTimeInterface $day = null): string
    {
        return self::text('refusals.'.$refusal->value, ['date' => $day?->format('d/m/Y') ?? '']);
    }

    /**
     * An amount kept in cents, «1.234,50 €»; «Sin valorar» when there is none
     */
    public static function cents(mixed $cents): string
    {
        return $cents === null ? ItemTexts::storedMoney(null) : ItemTexts::sum(CentsSum::fromDatabase($cents));
    }

    /**
     * «3 bienes · 9 unidades · Valor: 91,00 € · 1 sin valorar»; «Valor: Fuera de rango» for a
     * value past what an integer of cents holds
     */
    public static function totals(int $items, int $units, ?Money $value, int $unvalued): string
    {
        return ItemTexts::totals(new InventoryTotalsDTO($items, $units, $value, $unvalued));
    }

    /**
     * The public name of who closed or approved it, read when shown; never the account name,
     * except for an anonymized account, whose name is the anonymized one the core leaves
     */
    public static function person(?UserModel $account): string
    {
        if (! $account instanceof UserModel) {
            return self::text('nobody');
        }

        if ($account->anonymized_at !== null) {
            return (string) $account->name;
        }

        return PublicName::isMissing($account->display_name) ? self::text('nameless') : (string) $account->display_name;
    }

    /**
     * The copy of the items by category, in order of category and name, each with its lines
     * and the group's subtotal, added up through CentsSum so it never fails, whatever was stored
     *
     * @return list<array{category: string, items: list<array{name: string, units: string, value: string, details: list<string>}>, subtotal: string}>
     */
    public static function groups(InventoryClosingModel $closing): array
    {
        $groups = [];

        foreach ($closing->items()->orderBy('category_name')->orderBy('name')->orderBy('id')->get()->groupBy('category_name') as $category => $items) {
            $value = CentsSum::zero();
            $units = 0;
            $unvalued = 0;
            $lines = [];

            /** @var InventoryClosingItemModel $item */
            foreach ($items as $item) {
                $units += $item->quantity;

                if ($item->total_value_cents === null) {
                    $unvalued++;
                } else {
                    $value = $value->plus($item->total_value_cents);
                }

                $lines[] = [
                    'name' => $item->name,
                    'units' => trans_choice('inventory::messages.closings.items.units', $item->quantity, ['count' => $item->quantity]),
                    'value' => self::cents($item->total_value_cents),
                    'details' => self::details($item),
                ];
            }

            $groups[] = [
                'category' => (string) $category,
                'items' => $lines,
                'subtotal' => self::text('items.subtotal', ['category' => (string) $category]).': '.self::totals(count($lines), $units, $value->money(), $unvalued),
            ];
        }

        return $groups;
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    public static function firstNames(array $names): array
    {
        return array_slice($names, 0, self::WARNING_NAMES);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function text(string $key, array $replace = []): string
    {
        return (string) __('inventory::messages.closings.'.$key, $replace);
    }

    /**
     * «Local · Bueno · Compra · Adquirido el 01/03/2025», then what else the copy keeps
     *
     * @return list<string>
     */
    private static function details(InventoryClosingItemModel $item): array
    {
        $details = [implode(' · ', [
            $item->location_name,
            ItemTexts::condition($item->condition),
            ItemTexts::acquisitionType($item->acquisition_type),
            $item->acquired_on === null
                ? self::text('items.unknown_date')
                : self::text('items.acquired_on', ['date' => $item->acquired_on->format('d/m/Y')]),
        ])];

        if ($item->unit_value !== null) {
            $details[] = self::text('items.unit_value', ['value' => ItemTexts::storedMoney($item->unit_value)]);
        }

        if ($item->voucher_reference !== null) {
            $details[] = self::text('items.voucher', ['reference' => $item->voucher_reference]);
        }

        if ($item->book_value !== null) {
            $details[] = self::text('items.book_value', ['value' => ItemTexts::storedMoney($item->book_value)]);
        }

        if ($item->encumbrances !== null) {
            $details[] = self::text('items.encumbrances', ['encumbrances' => $item->encumbrances]);
        }

        return $details;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use App\Application\Services\SiteBrandingServiceInterface;
use Modules\Inventory\Domain\ValueObjects\CentsSum;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

/**
 * What the printable view of a closing shows: the site's name, the closing and its approval, the
 * copy of the items by category with each category's subtotal, the grand total and how many items
 * have no value. Totals are added in whole cents through CentsSum, so they never become a float
 * nor throw: past what an integer holds they read «Fuera de rango».
 */
final class ClosingPrintSheet
{
    /** Rows of the copy read at a time */
    private const int BATCH = 500;

    /**
     * @return array{
     *     siteName: string,
     *     label: string,
     *     closedOn: string,
     *     status: string,
     *     approved: bool,
     *     approvedOn: string|null,
     *     reference: string|null,
     *     closedBy: string,
     *     approvedBy: string|null,
     *     groups: list<array{category: string, lines: list<array{name: string, location: string, units: string, unitValue: string, value: string}>, units: string, value: string, unvalued: int}>,
     *     total: array{units: string, value: string},
     *     unvalued: int,
     *     unvaluedText: string,
     * }
     */
    public static function of(InventoryClosingModel $closing): array
    {
        /** @var array<string, array{lines: list<array{name: string, location: string, units: string, unitValue: string, value: string}>, units: int, value: CentsSum, valued: int, unvalued: int}> $groups */
        $groups = [];

        $copy = $closing->items()->orderBy('category_name')->orderBy('name')->orderBy('id')->lazy(self::BATCH);

        /** @var InventoryClosingItemModel $item */
        foreach ($copy as $item) {
            $group = $groups[$item->category_name] ?? ['lines' => [], 'units' => 0, 'value' => CentsSum::zero(), 'valued' => 0, 'unvalued' => 0];
            $group['units'] += $item->quantity;

            if ($item->total_value_cents === null) {
                $group['unvalued']++;
            } else {
                $group['value'] = $group['value']->plus($item->total_value_cents);
                $group['valued']++;
            }

            $group['lines'][] = [
                'name' => $item->name,
                'location' => $item->location_name,
                'units' => self::count($item->quantity),
                'unitValue' => $item->unit_value === null ? self::unvalued() : ItemTexts::storedMoney($item->unit_value),
                'value' => $item->total_value_cents === null ? self::unvalued() : self::sum(CentsSum::zero()->plus($item->total_value_cents)),
            ];

            $groups[$item->category_name] = $group;
        }

        $units = 0;
        $value = CentsSum::zero();
        $valued = 0;
        $unvalued = 0;
        $printed = [];

        foreach ($groups as $category => $group) {
            $units += $group['units'];
            $value = $value->plusSum($group['value']);
            $valued += $group['valued'];
            $unvalued += $group['unvalued'];

            $printed[] = [
                'category' => (string) $category,
                'lines' => $group['lines'],
                'units' => self::count($group['units']),
                'value' => $group['valued'] === 0 ? self::unvalued() : self::sum($group['value']),
                'unvalued' => $group['unvalued'],
            ];
        }

        return [
            'siteName' => app(SiteBrandingServiceInterface::class)->siteName(),
            'label' => $closing->label,
            'closedOn' => $closing->closed_on->format('d/m/Y'),
            'status' => ClosingTexts::status($closing->status),
            'approved' => $closing->isApproved(),
            'approvedOn' => $closing->approved_on?->format('d/m/Y'),
            'reference' => $closing->approval_reference,
            'closedBy' => ClosingTexts::person($closing->closer),
            'approvedBy' => $closing->isApproved() ? ClosingTexts::person($closing->approver) : null,
            'groups' => $printed,
            'total' => [
                'units' => self::count($units),
                'value' => $valued === 0 ? self::unvalued() : self::sum($value),
            ],
            'unvalued' => $unvalued,
            'unvaluedText' => trans_choice('inventory::messages.closings.print.unvalued', $unvalued, ['count' => $unvalued]),
        ];
    }

    /**
     * «1.234,50 €», or «Fuera de rango» past what an integer holds
     */
    private static function sum(CentsSum $sum): string
    {
        $money = $sum->money();

        return $money instanceof Money ? ItemTexts::money($money) : (string) __('inventory::messages.export.out_of_range');
    }

    private static function count(int $units): string
    {
        return number_format($units, 0, '', ClosingTexts::text('print.thousands'));
    }

    private static function unvalued(): string
    {
        return ItemTexts::storedMoney(null);
    }
}

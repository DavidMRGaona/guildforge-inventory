<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services\Import;

use App\Application\Spreadsheets\SpreadsheetHeader;
use BackedEnum;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\ImportColumn;
use Modules\Inventory\Domain\Enums\ItemCondition;

/**
 * The names a file may give a column or a choice: its label in the language shown or in
 * Spanish, or its code, compared as the core's reader compares headers (without capitals,
 * accents or extra spaces)
 */
final class ItemImportNames
{
    public static function column(ImportColumn $column, ?string $locale = null): string
    {
        return (string) __('inventory::messages.import.columns.'.$column->value, [], $locale);
    }

    public static function columnFor(string $header): ?ImportColumn
    {
        return self::lookup(ImportColumn::cases(), static fn (ImportColumn $column, ?string $locale): string => self::column($column, $locale))[SpreadsheetHeader::normalise($header)] ?? null;
    }

    public static function conditionFor(string $text): ?ItemCondition
    {
        return self::lookup(ItemCondition::cases(), static fn (ItemCondition $condition, ?string $locale): string => (string) __('inventory::messages.items.conditions.'.$condition->value, [], $locale))[SpreadsheetHeader::normalise($text)] ?? null;
    }

    public static function acquisitionTypeFor(string $text): ?AcquisitionType
    {
        return self::lookup(AcquisitionType::cases(), static fn (AcquisitionType $type, ?string $locale): string => (string) __('inventory::messages.items.acquisition_types.'.$type->value, [], $locale))[SpreadsheetHeader::normalise($text)] ?? null;
    }

    /**
     * @template T of BackedEnum
     *
     * @param  list<T>  $cases
     * @param  callable(T, ?string): string  $label
     * @return array<string, T> normalised name → case
     */
    private static function lookup(array $cases, callable $label): array
    {
        $names = [];

        foreach ($cases as $case) {
            foreach ([$label($case, null), $label($case, 'es'), (string) $case->value] as $name) {
                $names[SpreadsheetHeader::normalise($name)] ??= $case;
            }
        }

        return $names;
    }
}

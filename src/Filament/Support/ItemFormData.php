<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use DateTimeInterface;
use Modules\Inventory\Application\DTOs\ItemDetailsDTO;
use Modules\Inventory\Application\DTOs\NewItemDTO;

/**
 * Turns what the item form sends into the service's DTOs. Only the fields named here travel:
 * anything else in the form's state (a quantity or a location on the edit page) never reaches
 * the service.
 */
final class ItemFormData
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function details(array $data): ItemDetailsDTO
    {
        return new ItemDetailsDTO(
            name: self::text($data, 'name') ?? '',
            description: self::text($data, 'description'),
            categoryId: self::text($data, 'category_id') ?? '',
            condition: self::text($data, 'condition') ?? '',
            acquisitionType: self::text($data, 'acquisition_type') ?? '',
            acquiredOn: self::date($data['acquired_on'] ?? null),
            unitValue: self::amount($data['unit_value'] ?? null),
            voucherReference: self::text($data, 'voucher_reference'),
            bookValue: self::amount($data['book_value'] ?? null),
            encumbrances: self::text($data, 'encumbrances'),
            notes: self::text($data, 'notes'),
            imagePublicId: self::text($data, 'image_public_id'),
            barcode: self::text($data, 'barcode'),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function newItem(array $data): NewItemDTO
    {
        $quantity = $data['initial_quantity'] ?? null;

        return new NewItemDTO(
            details: self::details($data),
            locationId: self::text($data, 'location_id') ?? '',
            initialQuantity: is_numeric($quantity) ? (int) $quantity : 0,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    private static function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_string($value) && $value !== '' ? substr($value, 0, 10) : null;
    }

    /**
     * A number input may send a float: written back with two decimals, which validation already
     * allowed at most
     */
    public static function amount(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return number_format((float) $value, 2, '.', '');
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

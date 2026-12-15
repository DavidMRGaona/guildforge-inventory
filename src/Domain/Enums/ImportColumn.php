<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * The columns of a file to import, one per field of an item, in the template's order. The
 * photo is not among them: it is added later, item by item. The barcode comes last, so files
 * made before it was added keep their order.
 */
enum ImportColumn: string
{
    case Name = 'name';
    case Description = 'description';
    case Category = 'category';
    case Location = 'location';
    case Quantity = 'quantity';
    case Condition = 'condition';
    case AcquisitionType = 'acquisition_type';
    case AcquiredOn = 'acquired_on';
    case UnitValue = 'unit_value';
    case VoucherReference = 'voucher_reference';
    case BookValue = 'book_value';
    case Encumbrances = 'encumbrances';
    case Notes = 'notes';
    case Barcode = 'barcode';

    /**
     * Whether a file must have it: without it no item could be added
     */
    public function isRequired(): bool
    {
        return match ($this) {
            self::Name, self::Category, self::Location, self::Quantity, self::Condition, self::AcquisitionType => true,
            default => false,
        };
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * Why a cell of a file to import cannot be taken. Each one says what is wrong, never what the
 * cell holds.
 */
enum ImportProblem: string
{
    /** Empty where a value is needed */
    case Required = 'required';

    /** Longer than the field holds */
    case TooLong = 'too_long';

    /** A quantity that is not a whole number */
    case NotAWholeNumber = 'not_a_whole_number';

    /** A quantity below one or above what an item holds */
    case UnitsOutOfRange = 'units_out_of_range';

    /** No condition has that name */
    case UnknownCondition = 'unknown_condition';

    /** No acquisition type has that name */
    case UnknownAcquisitionType = 'unknown_acquisition_type';

    /** Not a date written as AAAA-MM-DD or DD/MM/AAAA, or a day that does not exist */
    case NotADate = 'not_a_date';

    /** After today in the display zone */
    case FutureDate = 'future_date';

    /** Not an amount of euros with at most two decimals, without sign or thousands separator */
    case NotAnAmount = 'not_an_amount';

    /** A unit value that, times the quantity, is more than an amount holds */
    case AmountTooHigh = 'amount_too_high';

    /** Not an EAN-13, EAN-8, UPC-A or ISBN, or a wrong check digit */
    case NotABarcode = 'not_a_barcode';
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * Why a retirement, a relocation or a count adjustment is refused
 */
enum MovementRefusal: string
{
    /** Every unit is retired already: nothing is left to retire, move or count */
    case NothingInForce = 'nothing_in_force';

    /** A retirement takes one unit at least and never more than are in force */
    case UnitsOutOfRange = 'units_out_of_range';

    /** Retiring every unit left needs it confirmed, also when someone retired some meanwhile */
    case EveryUnitUnconfirmed = 'every_unit_unconfirmed';

    /** A retirement for another reason, and every count adjustment, says why in a note */
    case NoteRequired = 'note_required';

    /** The item is kept there already */
    case SameLocation = 'same_location';

    /** The count is what it was: there is nothing to adjust */
    case CountUnchanged = 'count_unchanged';

    /** No unit left is a retirement, never a count adjustment */
    case CountToZero = 'count_to_zero';

    /** An item holds at most InventoryItem::MAX_UNITS units */
    case CountTooHigh = 'count_too_high';
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * What a movement of an item's history records
 */
enum MovementType: string
{
    /** Added by hand: `quantity_delta` is the units acquired */
    case Acquired = 'acquired';

    /** Units retired (`quantity_delta` < 0), with a reason */
    case Retired = 'retired';

    /** Every unit moved to another location */
    case Relocated = 'relocated';

    /** Only the condition changed: `changes` holds it */
    case ConditionChanged = 'condition_changed';

    /** Fields of the item corrected: `changes` holds each, before and after */
    case Corrected = 'corrected';

    /** Added by an import: `quantity_delta` is the units imported */
    case Imported = 'imported';

    /** A miscounted quantity put right, up or down (`quantity_delta` ≠ 0) */
    case CountAdjusted = 'count_adjusted';
}

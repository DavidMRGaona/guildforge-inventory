<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * Why a date of the inventory is refused: an acquisition date or the day a movement happened
 */
enum DateRefusal: string
{
    /** After today in the display zone */
    case Future = 'future';

    /**
     * On or before the day of the last closing, approved or not: the inventory is closed then,
     * and what was copied and what the inventory says now always agree. Recording something
     * earlier needs a closing not approved yet reopened.
     */
    case Closed = 'closed';
}

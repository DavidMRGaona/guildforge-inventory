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
}

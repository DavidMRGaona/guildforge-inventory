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

    /** On or before the day of the last approved closing: what the assembly saw stays as it was */
    case ApprovedClosing = 'approved_closing';
}

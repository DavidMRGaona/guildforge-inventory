<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * Why an acquisition date is refused
 */
enum AcquisitionDateRefusal: string
{
    /** After today in the display zone */
    case Future = 'future';
}

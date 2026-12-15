<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * Why units were retired: roto, perdido, vendido, donado, otro (with a note)
 */
enum RetirementReason: string
{
    case Broken = 'broken';
    case Lost = 'lost';
    case Sold = 'sold';
    case Donated = 'donated';
    case Other = 'other';
}

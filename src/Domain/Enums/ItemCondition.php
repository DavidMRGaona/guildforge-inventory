<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * The state an item is in: bueno, deteriorado, inservible
 */
enum ItemCondition: string
{
    case Good = 'good';
    case Worn = 'worn';
    case Unusable = 'unusable';
}

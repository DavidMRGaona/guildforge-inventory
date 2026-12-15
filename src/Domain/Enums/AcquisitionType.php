<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * How the association came to own an item: compra, donación, fabricación propia
 */
enum AcquisitionType: string
{
    case Purchase = 'purchase';
    case Donation = 'donation';
    case OwnProduction = 'own_production';
}

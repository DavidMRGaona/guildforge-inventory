<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * Where a closing of the inventory stands
 */
enum ClosingStatus: string
{
    /** Closed and waiting for the assembly: it may still be reopened */
    case Closed = 'closed';

    /** Approved by the assembly: final, never reopened or changed */
    case Approved = 'approved';
}

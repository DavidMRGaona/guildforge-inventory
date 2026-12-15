<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * Why closing, reopening or approving a closing of the inventory is refused
 */
enum ClosingRefusal: string
{
    /** A closing is never dated after today in the display zone */
    case FutureDate = 'future';

    /** Another closing waits for approval: it is approved or reopened first */
    case AnotherUnapproved = 'another_unapproved';

    /** A closing is dated after the last approved one */
    case NotAfterApproved = 'not_after_approved';

    /** Another closing has this label, whatever its capitals */
    case LabelTaken = 'label_taken';

    /** The closing is approved: it is never reopened, approved again or changed */
    case Approved = 'approved';

    /** The assembly approves a closing on or after its day */
    case ApprovalBeforeClosing = 'approval_before_closing';

    /** An approval is never dated after today in the display zone */
    case ApprovalInFuture = 'approval_future';

    /** The items add up to more than an integer of cents holds: never stored cut or as a float */
    case TotalOutOfRange = 'total_out_of_range';
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\ApprovalDTO;
use Modules\Inventory\Application\DTOs\ClosingPreviewDTO;
use Modules\Inventory\Domain\Entities\Closing;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Exceptions\ClosingNotFoundException;
use Modules\Inventory\Domain\Exceptions\ClosingRefusedException;

/**
 * The one way closings of the inventory are made, reopened and approved. One closing waits for
 * approval at a time, each is dated after the last approved one and labelled apart from every
 * other, and an approved one is final: nothing here changes or deletes it. Who may do it is the
 * panel's to check; what may be done is checked here again.
 */
interface ClosingServiceInterface
{
    /**
     * Why closing the inventory with this label on this day is refused now, if it is: what the
     * panel's fields ask before closing
     *
     * @throws InvalidArgumentException when the day is not written as Y-m-d
     */
    public function refusal(string $label, string $closedOn): ?ClosingRefusal;

    /**
     * Why closing the inventory on this day is refused now, if it is: after today, while another
     * closing waits for approval, or on or before the last approved one
     *
     * @throws InvalidArgumentException when the day is not written as Y-m-d
     */
    public function dateRefusal(string $closedOn): ?ClosingRefusal;

    /**
     * Whether another closing has this label, ignoring capitals and surrounding spaces
     */
    public function isLabelTaken(string $label): bool;

    /**
     * What closing the inventory on this day would copy, and what is worth telling first;
     * nothing is written
     *
     * @throws InvalidArgumentException when the day is not written as Y-m-d
     */
    public function preview(string $closedOn): ClosingPreviewDTO;

    /**
     * Copies the inventory as it stood at the end of the day, in one transaction, and leaves the
     * closing waiting for approval
     *
     * @throws ClosingRefusedException also when the items add up past what an integer of cents holds
     * @throws InvalidArgumentException when the label is blank or too long, or the day malformed
     */
    public function close(string $label, string $closedOn, ?string $actorId): Closing;

    /**
     * Deletes a closing still waiting for approval, and its copy, so the data can be corrected
     * and the inventory closed again
     *
     * @throws ClosingNotFoundException
     * @throws ClosingRefusedException when it is approved
     */
    public function reopen(string $id): void;

    /**
     * Why the assembly may not approve the closing on that day, if it may not: what the panel's
     * field asks before approving
     *
     * @throws ClosingNotFoundException
     * @throws InvalidArgumentException when the day is not written as Y-m-d
     */
    public function approvalRefusal(string $id, string $approvedOn): ?ClosingRefusal;

    /**
     * Records the general assembly that approved the closing: final from then on
     *
     * @throws ClosingNotFoundException
     * @throws ClosingRefusedException
     * @throws InvalidArgumentException when the day is malformed or the minutes not named
     */
    public function approve(string $id, ApprovalDTO $approval, ?string $actorId): Closing;
}

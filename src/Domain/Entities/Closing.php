<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Entities;

use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Enums\ClosingStatus;
use Modules\Inventory\Domain\Exceptions\ClosingRefusedException;
use Modules\Inventory\Domain\ValueObjects\ClosedItem;
use Modules\Inventory\Domain\ValueObjects\ClosingTotals;
use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * The inventory closed on a day, as the general assembly is shown it. Its copy of the items and
 * its totals are worked out once, when it is closed, and never change; it waits for approval
 * (and may be reopened, which deletes it) until the assembly approves it, after which it is final.
 */
final class Closing
{
    public const int LABEL_MAX_LENGTH = 100;

    public const int REFERENCE_MAX_LENGTH = 200;

    private function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly DateTimeImmutable $closedOn,
        public private(set) ClosingStatus $status,
        public private(set) ?DateTimeImmutable $approvedOn,
        public private(set) ?string $approvalReference,
        public readonly ?string $closedBy,
        public private(set) ?string $approvedBy,
        public readonly int $itemsCount,
        public readonly int $unitsCount,
        public readonly Money $totalValue,
        public readonly int $unvaluedCount,
    ) {}

    /**
     * A new closing of these items, waiting for approval. The value sums only the valued items;
     * the others are counted apart, never as 0 €. A value past what an integer of cents holds
     * refuses the closing rather than storing it wrong.
     *
     * @param  list<ClosedItem>  $items
     *
     * @throws InvalidArgumentException when the label is blank or too long
     * @throws ClosingRefusedException when the value is out of range
     */
    public static function close(string $id, string $label, DateTimeImmutable $closedOn, ?string $closedBy, array $items): self
    {
        $totals = ClosingTotals::of($items);
        $value = $totals->value->money() ?? throw ClosingRefusedException::because(ClosingRefusal::TotalOutOfRange);

        return new self($id, self::label($label), $closedOn->setTime(0, 0), ClosingStatus::Closed, null, null, $closedBy, null, $totals->items, $totals->units, $value, $totals->unvalued);
    }

    /**
     * A closing as it was stored
     */
    public static function restore(
        string $id,
        string $label,
        DateTimeImmutable $closedOn,
        ClosingStatus $status,
        ?DateTimeImmutable $approvedOn,
        ?string $approvalReference,
        ?string $closedBy,
        ?string $approvedBy,
        int $itemsCount,
        int $unitsCount,
        Money $totalValue,
        int $unvaluedCount,
    ): self {
        return new self($id, $label, $closedOn, $status, $approvedOn, $approvalReference, $closedBy, $approvedBy, $itemsCount, $unitsCount, $totalValue, $unvaluedCount);
    }

    /**
     * The label as it is stored: without spaces (any Unicode space) at either end
     *
     * @throws InvalidArgumentException when it is blank or too long
     */
    public static function label(string $label): string
    {
        $label = (string) preg_replace('/^\s+|\s+$/u', '', $label);

        if ($label === '' || mb_strlen($label) > self::LABEL_MAX_LENGTH) {
            throw new InvalidArgumentException('A closing is labelled with 1 to '.self::LABEL_MAX_LENGTH.' characters');
        }

        return $label;
    }

    /**
     * What two labels are compared by: no surrounding spaces, lower case as Unicode understands it
     */
    public static function labelKey(string $label): string
    {
        return mb_strtolower((string) preg_replace('/^\s+|\s+$/u', '', $label));
    }

    /**
     * Why the assembly may not approve it on that day, if it may not: never twice, never before
     * the closing's day, never after today
     */
    public function approvalRefusal(DateTimeImmutable $approvedOn, DateTimeImmutable $today): ?ClosingRefusal
    {
        return match (true) {
            $this->status === ClosingStatus::Approved => ClosingRefusal::Approved,
            $approvedOn->format('Y-m-d') < $this->closedOn->format('Y-m-d') => ClosingRefusal::ApprovalBeforeClosing,
            $approvedOn->format('Y-m-d') > $today->format('Y-m-d') => ClosingRefusal::ApprovalInFuture,
            default => null,
        };
    }

    /**
     * Records the assembly that approved it: final from now on
     *
     * @throws ClosingRefusedException
     * @throws InvalidArgumentException when the minutes are not named or the name is too long
     */
    public function approve(DateTimeImmutable $approvedOn, string $reference, ?string $approvedBy, DateTimeImmutable $today): void
    {
        $refusal = $this->approvalRefusal($approvedOn, $today);

        if ($refusal instanceof ClosingRefusal) {
            throw ClosingRefusedException::because($refusal);
        }

        $reference = (string) preg_replace('/^\s+|\s+$/u', '', $reference);

        if ($reference === '' || mb_strlen($reference) > self::REFERENCE_MAX_LENGTH) {
            throw new InvalidArgumentException('An approval names its minutes in 1 to '.self::REFERENCE_MAX_LENGTH.' characters');
        }

        $this->status = ClosingStatus::Approved;
        $this->approvedOn = $approvedOn->setTime(0, 0);
        $this->approvalReference = $reference;
        $this->approvedBy = $approvedBy;
    }

    /**
     * Only a closing still waiting for approval is reopened
     *
     * @throws ClosingRefusedException
     */
    public function assertReopenable(): void
    {
        if ($this->status === ClosingStatus::Approved) {
            throw ClosingRefusedException::because(ClosingRefusal::Approved);
        }
    }

    public function isApproved(): bool
    {
        return $this->status === ClosingStatus::Approved;
    }
}

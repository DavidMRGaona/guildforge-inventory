<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\ApprovalDTO;
use Modules\Inventory\Application\DTOs\ClosingPreviewDTO;
use Modules\Inventory\Application\Services\ClosingServiceInterface;
use Modules\Inventory\Domain\Entities\Closing;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Exceptions\ClosingNotFoundException;
use Modules\Inventory\Domain\Exceptions\ClosingRefusedException;
use Modules\Inventory\Domain\Repositories\ClosingRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\ClosingTotals;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\InventoryWriteLock;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Queries\InventoryAtDateQuery;

final readonly class ClosingService implements ClosingServiceInterface
{
    public function __construct(
        private ClosingRepositoryInterface $closings,
        private InventoryAtDateQuery $inventoryAtDate,
        private TimezoneServiceInterface $timezones,
        private InventoryWriteLock $writeLock,
    ) {}

    public function refusal(string $label, string $closedOn): ?ClosingRefusal
    {
        return $this->dateRefusal($closedOn) ?? ($this->isLabelTaken($label) ? ClosingRefusal::LabelTaken : null);
    }

    public function dateRefusal(string $closedOn): ?ClosingRefusal
    {
        $day = $this->date($closedOn);

        // Calendar days compared as written: today is the display zone's
        if ($day->format('Y-m-d') > $this->today()) {
            return ClosingRefusal::FutureDate;
        }

        if ($this->closings->anyUnapproved()) {
            return ClosingRefusal::AnotherUnapproved;
        }

        $lastApproved = $this->closings->lastApprovedClosedOn();

        if ($lastApproved instanceof DateTimeImmutable && $day->format('Y-m-d') <= $lastApproved->format('Y-m-d')) {
            return ClosingRefusal::NotAfterApproved;
        }

        return null;
    }

    public function isLabelTaken(string $label): bool
    {
        return $this->closings->labelTaken($label);
    }

    public function preview(string $closedOn): ClosingPreviewDTO
    {
        $inventory = $this->inventoryAtDate->at($this->date($closedOn));
        // Totals as the closing would work them out, told also when they would refuse it
        $totals = ClosingTotals::of($inventory->items);

        return new ClosingPreviewDTO(
            items: $totals->items,
            units: $totals->units,
            value: $totals->value->money(),
            unvalued: $totals->unvalued,
            laterMovements: $inventory->laterMovements,
            acquiredLater: $inventory->acquiredLater,
        );
    }

    public function close(string $label, string $closedOn, ?string $actorId): Closing
    {
        $label = Closing::label($label);
        $day = $this->date($closedOn);

        return DB::transaction(function () use ($label, $day, $actorId): Closing {
            // First: no movement, new item, import or deletion until it is stored, and none under
            // way now. They check again once they get the lock, so they see it after
            $this->writeLock->forClosing();
            $refusal = $this->refusal($label, $day->format('Y-m-d'));

            if ($refusal instanceof ClosingRefusal) {
                throw ClosingRefusedException::because($refusal);
            }

            $inventory = $this->inventoryAtDate->at($day);
            $closing = Closing::close(Str::uuid7()->toString(), $label, $day, $actorId, $inventory->items);
            // One written meanwhile is stopped by the unique indexes and refused the same way
            $this->closings->add($closing, $inventory->items);

            return $closing;
        });
    }

    public function reopen(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $closing = $this->closings->findForUpdate($id) ?? throw ClosingNotFoundException::withId($id);
            $closing->assertReopenable();
            $this->closings->delete($id);
        });
    }

    public function approvalRefusal(string $id, string $approvedOn): ?ClosingRefusal
    {
        $closing = $this->closings->find($id) ?? throw ClosingNotFoundException::withId($id);

        return $closing->approvalRefusal($this->date($approvedOn), $this->timezones->today());
    }

    public function approve(string $id, ApprovalDTO $approval, ?string $actorId): Closing
    {
        $approvedOn = $this->date($approval->approvedOn);

        return DB::transaction(function () use ($id, $approval, $approvedOn, $actorId): Closing {
            // Locked, so a reopening or another approval meanwhile waits and then finds it as it is
            $closing = $this->closings->findForUpdate($id) ?? throw ClosingNotFoundException::withId($id);
            $closing->approve($approvedOn, $approval->reference, $actorId, $this->timezones->today());
            $this->closings->save($closing);

            return $closing;
        });
    }

    private function today(): string
    {
        return $this->timezones->today()->format('Y-m-d');
    }

    /**
     * @throws InvalidArgumentException when it is not a date written as Y-m-d
     */
    private function date(string $day): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($day));

        if (! $date instanceof DateTimeImmutable || $date->format('Y-m-d') !== trim($day)) {
            throw new InvalidArgumentException('A date is written as Y-m-d');
        }

        return $date;
    }
}

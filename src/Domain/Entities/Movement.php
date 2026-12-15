<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Entities;

use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Inventory\Domain\Enums\MovementType;
use Modules\Inventory\Domain\Enums\RetirementReason;

/**
 * One entry of an item's history, written with the change it records and never edited after.
 * `occurredOn` is the calendar day the fact happened, which may be earlier than the day it was
 * written down.
 */
final readonly class Movement
{
    /**
     * @param  array<string, array{from: string|null, to: string|null}>|null  $changes
     */
    public function __construct(
        public string $id,
        public string $itemId,
        public MovementType $type,
        public DateTimeImmutable $occurredOn,
        public ?string $actorId,
        public ?int $quantityDelta = null,
        public ?RetirementReason $retirementReason = null,
        public ?string $fromLocationId = null,
        public ?string $toLocationId = null,
        public ?array $changes = null,
        public ?string $note = null,
    ) {}

    /**
     * The item was added by hand with these units
     */
    public static function acquired(string $id, string $itemId, int $units, DateTimeImmutable $occurredOn, ?string $actorId): self
    {
        if ($units < 1) {
            throw new InvalidArgumentException('An acquisition adds at least one unit');
        }

        return new self($id, $itemId, MovementType::Acquired, $occurredOn->setTime(0, 0), $actorId, quantityDelta: $units);
    }

    /**
     * Fields of the item were corrected. When the condition is all that changed it is a
     * condition change; any other field, the condition included or not, makes it a correction.
     *
     * @param  non-empty-array<string, array{from: string|null, to: string|null}>  $changes
     */
    public static function revision(string $id, string $itemId, array $changes, DateTimeImmutable $occurredOn, ?string $actorId): self
    {
        $type = array_keys($changes) === ['condition'] ? MovementType::ConditionChanged : MovementType::Corrected;

        return new self($id, $itemId, $type, $occurredOn->setTime(0, 0), $actorId, changes: $changes);
    }
}

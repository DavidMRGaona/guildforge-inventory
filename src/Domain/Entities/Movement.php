<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Entities;

use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Inventory\Domain\Enums\MovementRefusal;
use Modules\Inventory\Domain\Enums\MovementType;
use Modules\Inventory\Domain\Enums\RetirementReason;
use Modules\Inventory\Domain\Exceptions\MovementRefusedException;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;

/**
 * One entry of an item's history, written with the change it records and never edited after.
 * `occurredOn` is the calendar day the fact happened, which may be earlier than the day it was
 * written down. What it shows is kept as it was then: a relocation keeps the names of both
 * locations and a correction the name of each category, so renaming or deleting them later never
 * changes the history.
 */
final readonly class Movement
{
    public const int NOTE_MAX_LENGTH = 1000;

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
        public ?string $fromLocationName = null,
        public ?string $toLocationName = null,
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
     * The item was added by an import with these units, dated the day it was registered
     */
    public static function imported(string $id, string $itemId, int $units, DateTimeImmutable $occurredOn, ?string $actorId): self
    {
        if ($units < 1) {
            throw new InvalidArgumentException('An import adds at least one unit');
        }

        return new self($id, $itemId, MovementType::Imported, $occurredOn->setTime(0, 0), $actorId, quantityDelta: $units);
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

    /**
     * Units no longer had, for a reason; another reason needs a note that says what happened
     *
     * @throws MovementRefusedException when the note is missing
     * @throws InvalidArgumentException when no unit is retired or the note is too long
     */
    public static function retired(
        string $id,
        string $itemId,
        int $units,
        RetirementReason $reason,
        DateTimeImmutable $occurredOn,
        ?string $note,
        ?string $actorId,
    ): self {
        if ($units < 1) {
            throw new InvalidArgumentException('A retirement takes at least one unit');
        }

        $note = self::note($note);

        if ($reason === RetirementReason::Other && $note === null) {
            throw MovementRefusedException::because(MovementRefusal::NoteRequired);
        }

        return new self($id, $itemId, MovementType::Retired, $occurredOn->setTime(0, 0), $actorId,
            quantityDelta: -$units, retirementReason: $reason, note: $note);
    }

    /**
     * Every unit moved, with the name of each location as it is now
     *
     * @throws InvalidArgumentException when it stays where it was or the note is too long
     */
    public static function relocated(
        string $id,
        string $itemId,
        Location $from,
        Location $to,
        DateTimeImmutable $occurredOn,
        ?string $note,
        ?string $actorId,
    ): self {
        if ($from->id === $to->id) {
            throw new InvalidArgumentException('A relocation goes to another location');
        }

        return new self($id, $itemId, MovementType::Relocated, $occurredOn->setTime(0, 0), $actorId,
            fromLocationId: $from->id, toLocationId: $to->id, note: self::note($note),
            fromLocationName: $from->name->value, toLocationName: $to->name->value);
    }

    /**
     * A miscounted quantity put right by this difference, with the note that says why
     *
     * @throws MovementRefusedException when the note is missing
     * @throws InvalidArgumentException when nothing changes or the note is too long
     */
    public static function countAdjusted(
        string $id,
        string $itemId,
        int $difference,
        DateTimeImmutable $occurredOn,
        ?string $note,
        ?string $actorId,
    ): self {
        if ($difference === 0) {
            throw new InvalidArgumentException('A count adjustment changes the units');
        }

        $note = self::note($note);

        if ($note === null) {
            throw MovementRefusedException::because(MovementRefusal::NoteRequired);
        }

        return new self($id, $itemId, MovementType::CountAdjusted, $occurredOn->setTime(0, 0), $actorId,
            quantityDelta: $difference, note: $note);
    }

    /**
     * Stored without surrounding spaces; a blank note is none
     *
     * @throws InvalidArgumentException when longer than NOTE_MAX_LENGTH
     */
    private static function note(?string $note): ?string
    {
        $note = CatalogueName::normalise((string) $note);

        if (mb_strlen($note) > self::NOTE_MAX_LENGTH) {
            throw new InvalidArgumentException('A note has at most '.self::NOTE_MAX_LENGTH.' characters');
        }

        return $note === '' ? null : $note;
    }
}

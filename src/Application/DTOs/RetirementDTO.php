<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

/**
 * Units of an item that are no longer had: how many, why (a RetirementReason value), on which day
 * ("Y-m-d"), a note, required when the reason is «other», and whether retiring every unit left
 * was confirmed, without which such a retirement is refused
 */
final readonly class RetirementDTO
{
    public function __construct(
        public int $units,
        public string $reason,
        public string $occurredOn,
        public ?string $note,
        public bool $everyUnitConfirmed = false,
    ) {}
}

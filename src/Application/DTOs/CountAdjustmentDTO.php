<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

/**
 * The units of an item really in force, counted on a day ("Y-m-d"), and the note that says why
 * the count was wrong
 */
final readonly class CountAdjustmentDTO
{
    public function __construct(
        public int $quantity,
        public string $occurredOn,
        public ?string $note,
    ) {}
}

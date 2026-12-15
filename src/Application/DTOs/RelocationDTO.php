<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

/**
 * Every unit of an item moved to another location, on a day ("Y-m-d"), with an optional note
 */
final readonly class RelocationDTO
{
    public function __construct(
        public string $locationId,
        public string $occurredOn,
        public ?string $note,
    ) {}
}

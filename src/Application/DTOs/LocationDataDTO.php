<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

/**
 * What the panel form sends to create or edit a location, as typed
 */
final readonly class LocationDataDTO
{
    public function __construct(
        public string $name,
        public ?string $description,
    ) {}
}

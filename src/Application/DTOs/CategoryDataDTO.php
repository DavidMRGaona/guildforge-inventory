<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

/**
 * What the panel form sends to create or edit a category, as typed
 */
final readonly class CategoryDataDTO
{
    public function __construct(
        public string $name,
    ) {}
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

/**
 * A new item: its details, where it is kept and how many units were acquired
 */
final readonly class NewItemDTO
{
    public function __construct(
        public ItemDetailsDTO $details,
        public string $locationId,
        public int $initialQuantity,
    ) {}
}

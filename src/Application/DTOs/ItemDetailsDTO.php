<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

/**
 * The fields of an item that may be corrected, as the panel form sends them: dates as
 * "Y-m-d", amounts as decimal strings with a point ("12.50"), choices by their value, the barcode
 * as typed or read (Barcode normalises it). Location
 * and quantities are not here: only movements change them.
 */
final readonly class ItemDetailsDTO
{
    public function __construct(
        public string $name,
        public ?string $description,
        public string $categoryId,
        public string $condition,
        public string $acquisitionType,
        public ?string $acquiredOn,
        public ?string $unitValue,
        public ?string $voucherReference,
        public ?string $bookValue,
        public ?string $encumbrances,
        public ?string $notes,
        public ?string $imagePublicId,
        public ?string $barcode = null,
    ) {}
}

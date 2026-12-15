<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs\Import;

/**
 * How an import went: every item written, or none and the preview that says why
 */
final readonly class ItemImportResultDTO
{
    public function __construct(
        public bool $imported,
        public ItemImportPreviewDTO $preview,
    ) {}
}

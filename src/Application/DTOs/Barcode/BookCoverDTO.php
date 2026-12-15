<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs\Barcode;

/**
 * A book's cover, already checked to be a JPEG or a PNG by its content
 */
final readonly class BookCoverDTO
{
    /**
     * @param  'jpg'|'png'  $extension  the one its content says
     */
    public function __construct(
        public string $bytes,
        public string $extension,
    ) {}
}

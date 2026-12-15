<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use Modules\Inventory\Application\DTOs\Barcode\BookCoverDTO;
use Modules\Inventory\Application\DTOs\Barcode\BookDTO;
use Modules\Inventory\Domain\Exceptions\BookCatalogueUnavailableException;
use Modules\Inventory\Domain\ValueObjects\Barcode;

/**
 * A catalogue of books asked by ISBN alone: nothing else about the site or the person leaves
 */
interface BookCatalogueInterface
{
    /**
     * The book, or null when the catalogue does not know it or knows no title
     *
     * @throws BookCatalogueUnavailableException when the catalogue cannot be read
     */
    public function find(Barcode $isbn): ?BookDTO;

    /**
     * The book's cover, or null when there is none or it cannot be fetched or used. Never throws.
     */
    public function cover(Barcode $isbn): ?BookCoverDTO;
}

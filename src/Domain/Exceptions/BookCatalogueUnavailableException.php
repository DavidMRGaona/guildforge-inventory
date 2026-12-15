<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use RuntimeException;

/**
 * The catalogue of books could not be read. Never carries what it answered.
 */
final class BookCatalogueUnavailableException extends RuntimeException
{
    public static function make(): self
    {
        return new self('The catalogue of books could not be read');
    }
}

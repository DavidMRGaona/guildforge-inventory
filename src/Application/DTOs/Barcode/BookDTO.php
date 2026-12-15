<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs\Barcode;

/**
 * What a catalogue of books says of an ISBN, as plain text already cleaned and cut to what an
 * item holds
 */
final readonly class BookDTO
{
    /**
     * @param  list<string>  $authors
     * @param  list<string>  $publishers
     */
    public function __construct(
        public string $title,
        public array $authors,
        public array $publishers,
    ) {}
}

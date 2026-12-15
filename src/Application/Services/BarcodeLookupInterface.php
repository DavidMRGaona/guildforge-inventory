<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use Modules\Inventory\Application\DTOs\Barcode\BarcodeLookupResultDTO;

/**
 * What a barcode read or typed in the item form finds: an item that already has it, else, for a
 * book, what the catalogue of books says, else nothing. Lookups and covers count together,
 * MAX_PER_MINUTE per account. Nothing here writes an item; who may look is the panel's to check.
 */
interface BarcodeLookupInterface
{
    /** Lookups and covers an account may ask for within a minute */
    public const int MAX_PER_MINUTE = 20;

    /** Where covers are stored, with the year and month below it: where the panel uploads photos of items */
    public const string COVER_FOLDER = 'inventory/items/';

    /**
     * Never throws: a catalogue that cannot be read is an outcome
     *
     * @param  string|null  $exceptItemId  the item being edited, never offered to itself
     */
    public function lookUp(string $typed, string $actorId, ?string $exceptItemId = null): BarcodeLookupResultDTO;

    /**
     * Fetches the cover of a book and stores it where the panel stores photos of items, under a
     * name of its own; the path as an item keeps it, or null when it is no book, it has no
     * cover, the cover cannot be used or the account asked too much. Called only when the item
     * is saved, so a form left unsaved uploads nothing. Never throws.
     */
    public function coverFor(string $typed, string $actorId): ?string;
}

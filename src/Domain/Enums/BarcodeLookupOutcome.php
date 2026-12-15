<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Enums;

/**
 * What reading or typing a barcode found. Only an item or a book fill anything, and only once
 * the person accepts it; every other outcome leaves the code alone in the form.
 */
enum BarcodeLookupOutcome: string
{
    /** Not an EAN-13, EAN-8, UPC-A or ISBN, or a wrong check digit */
    case Invalid = 'invalid';

    /** Too many lookups by the account this minute: nothing was asked */
    case Limited = 'limited';

    /** Another item already has the code */
    case ExistingItem = 'existing_item';

    /** A book Open Library knows */
    case Book = 'book';

    /** Nothing known about it: only the code is kept */
    case NotFound = 'not_found';

    /** Open Library could not be read */
    case Unavailable = 'unavailable';
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

/**
 * The photos the items let go of, deleted by the module itself (inventory#24): their folder is
 * hidden from the media library, so the core never deletes them. A photo is deleted once the
 * transaction around the call commits (at once outside one), only under FOLDER, and only while
 * nothing on the site uses it then, a disabled module included. A rolled back change deletes
 * nothing, an impersonation deletes nothing, and a failure is logged and never reaches the caller.
 */
interface ItemPhotoFilesInterface
{
    /** Every folder of the module: nothing outside it is ever deleted */
    public const string FOLDER = 'inventory/';

    /** The type of the module's media source, stored with each usage in the core's index */
    public const string MEDIA_SOURCE_TYPE = 'inventory.items';

    public function deleteWhenUnused(string $storedPath): void;
}

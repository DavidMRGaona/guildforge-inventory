<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Authorization;

/**
 * The module's permissions, as the core stores them (`<module>:<name>`). None is suggested for
 * any role: an administrator gives them to the roles of the board in the role editor.
 */
final class InventoryPermissions
{
    /** See the items, their history and the closings; export and print them */
    public const string VIEW_ANY = 'inventory:inventory.view_any';

    /** Add, edit, retire, move and import items; manage categories and locations */
    public const string MANAGE = 'inventory:inventory.manage';

    /** Close, reopen and approve closings */
    public const string CLOSE = 'inventory:inventory.close';
}

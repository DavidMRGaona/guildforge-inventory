<?php

declare(strict_types=1);

namespace Modules\Inventory\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;

/**
 * Categories are listed with `inventory.view_any` and written with `inventory.manage`, which
 * also lists them, since it manages them. One at a time: there is no bulk deletion.
 */
final class InventoryCategoryPolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorizeAny($user, [InventoryPermissions::VIEW_ANY, InventoryPermissions::MANAGE]);
    }

    public function view(UserModel $user, InventoryCategoryModel $category): bool
    {
        return $this->viewAny($user);
    }

    public function create(UserModel $user): bool
    {
        return $this->authorize($user, InventoryPermissions::MANAGE);
    }

    public function update(UserModel $user, InventoryCategoryModel $category): bool
    {
        return $this->authorize($user, InventoryPermissions::MANAGE);
    }

    public function reorder(UserModel $user): bool
    {
        return $this->authorize($user, InventoryPermissions::MANAGE);
    }

    public function delete(UserModel $user, InventoryCategoryModel $category): bool
    {
        return $this->authorize($user, InventoryPermissions::MANAGE);
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, InventoryCategoryModel $category): bool
    {
        return false;
    }

    public function restore(UserModel $user, InventoryCategoryModel $category): bool
    {
        return false;
    }
}

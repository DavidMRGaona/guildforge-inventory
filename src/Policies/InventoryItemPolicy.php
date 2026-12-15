<?php

declare(strict_types=1);

namespace Modules\Inventory\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

/**
 * Items are seen with `inventory.view_any` and written with `inventory.manage`, which also sees
 * them. `inventory.close` gives nothing here. One at a time: there is no bulk deletion. Exported
 * only with `inventory.view_any`.
 */
final class InventoryItemPolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorizeAny($user, [InventoryPermissions::VIEW_ANY, InventoryPermissions::MANAGE]);
    }

    public function view(UserModel $user, InventoryItemModel $item): bool
    {
        return $this->viewAny($user);
    }

    /**
     * «Exportar» the inventory: only with `inventory.view_any`, never with `inventory.manage` alone
     */
    public function export(UserModel $user): bool
    {
        return $this->authorize($user, InventoryPermissions::VIEW_ANY);
    }

    public function create(UserModel $user): bool
    {
        return $this->authorize($user, InventoryPermissions::MANAGE);
    }

    public function update(UserModel $user, InventoryItemModel $item): bool
    {
        return $this->authorize($user, InventoryPermissions::MANAGE);
    }

    public function delete(UserModel $user, InventoryItemModel $item): bool
    {
        return $this->authorize($user, InventoryPermissions::MANAGE);
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, InventoryItemModel $item): bool
    {
        return false;
    }

    public function restore(UserModel $user, InventoryItemModel $item): bool
    {
        return false;
    }
}

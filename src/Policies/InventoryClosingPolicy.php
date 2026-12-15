<?php

declare(strict_types=1);

namespace Modules\Inventory\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

/**
 * Closings are seen with `inventory.view_any`, and closed, reopened and approved with
 * `inventory.close`, which also sees them; exported and printed only with `inventory.view_any`.
 * `inventory.manage` gives nothing here. They are never created, edited or deleted as records:
 * closing, reopening (only one waiting for approval) and approving (only once) are the only
 * changes, and ClosingServiceInterface checks them again.
 */
final class InventoryClosingPolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorizeAny($user, [InventoryPermissions::VIEW_ANY, InventoryPermissions::CLOSE]);
    }

    public function view(UserModel $user, InventoryClosingModel $closing): bool
    {
        return $this->viewAny($user);
    }

    /**
     * «Exportar» and «Imprimir» a closing: only with `inventory.view_any`, never with
     * `inventory.close` alone
     */
    public function export(UserModel $user, ?InventoryClosingModel $closing = null): bool
    {
        return $this->authorize($user, InventoryPermissions::VIEW_ANY);
    }

    /**
     * «Cerrar inventario»
     */
    public function close(UserModel $user): bool
    {
        return $this->authorize($user, InventoryPermissions::CLOSE);
    }

    public function reopen(UserModel $user, InventoryClosingModel $closing): bool
    {
        return ! $closing->isApproved() && $this->authorize($user, InventoryPermissions::CLOSE);
    }

    public function approve(UserModel $user, InventoryClosingModel $closing): bool
    {
        return ! $closing->isApproved() && $this->authorize($user, InventoryPermissions::CLOSE);
    }

    public function create(UserModel $user): bool
    {
        return false;
    }

    public function update(UserModel $user, InventoryClosingModel $closing): bool
    {
        return false;
    }

    public function delete(UserModel $user, InventoryClosingModel $closing): bool
    {
        return false;
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, InventoryClosingModel $closing): bool
    {
        return false;
    }

    public function restore(UserModel $user, InventoryClosingModel $closing): bool
    {
        return false;
    }
}

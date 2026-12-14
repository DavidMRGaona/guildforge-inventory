<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature;

use App\Application\Authorization\Services\PermissionRegistryInterface;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Tests\Support\Modules\ModuleTestCase;

final class PermissionsTest extends ModuleTestCase
{
    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    public function test_enabling_the_module_registers_its_three_permissions(): void
    {
        $registry = $this->app->make(PermissionRegistryInterface::class);

        // The keys the policies check, written out as the core stores them
        foreach (['inventory:inventory.view_any', 'inventory:inventory.manage', 'inventory:inventory.close'] as $key) {
            $this->assertTrue($registry->has($key), $key);
        }
    }

    public function test_the_labels_are_translated_and_grouped_under_the_module(): void
    {
        $labels = [];

        foreach ($this->app->make(PermissionRegistryInterface::class)->forModule('inventory') as $permission) {
            $labels[$permission->key] = $permission->label;
            $this->assertSame('Inventario', $permission->group);
            $this->assertNotSame('', (string) $permission->description, $permission->key);
        }

        $this->assertSame([
            InventoryPermissions::VIEW_ANY => 'Ver el inventario',
            InventoryPermissions::MANAGE => 'Gestionar el inventario',
            InventoryPermissions::CLOSE => 'Cerrar y aprobar el inventario',
        ], $labels);
    }

    /**
     * The inventory belongs to the board: an administrator ticks each permission for the roles
     * the association creates, and none is suggested for any role.
     */
    public function test_no_permission_is_suggested_for_any_role(): void
    {
        foreach ($this->app->make(PermissionRegistryInterface::class)->forModule('inventory') as $permission) {
            $this->assertSame([], $permission->defaultRoles, $permission->key);
            $this->assertFalse($permission->adminOnly, $permission->key);
        }
    }
}

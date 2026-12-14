<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature;

use Modules\Inventory\Database\Seeders\DevelopmentSeeder;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Example categories and locations for a development site. The core runs every module seeder
 * when the module is enabled, production included, so it writes nothing outside `local`.
 */
final class DevelopmentSeederTest extends ModuleTestCase
{
    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        // database/ is outside the module's autoloaded src/
        require_once dirname(__DIR__, 2).'/database/seeders/DevelopmentSeeder.php';
    }

    public function test_outside_a_development_site_it_writes_nothing(): void
    {
        $this->seed(DevelopmentSeeder::class);

        $this->assertSame(0, InventoryCategoryModel::query()->count());
        $this->assertSame(0, InventoryLocationModel::query()->count());
    }

    public function test_on_a_development_site_it_adds_the_examples_once(): void
    {
        $this->app['env'] = 'local';

        $this->seed(DevelopmentSeeder::class);
        $this->seed(DevelopmentSeeder::class);

        $this->assertSame(
            ['Material de juego', 'Mobiliario', 'Libros y manuales', 'Equipos'],
            InventoryCategoryModel::query()->orderBy('sort')->pluck('name')->all(),
        );
        $this->assertSame(
            ['Local', 'Armario', 'Almacén'],
            InventoryLocationModel::query()->orderBy('sort')->pluck('name')->all(),
        );
    }
}

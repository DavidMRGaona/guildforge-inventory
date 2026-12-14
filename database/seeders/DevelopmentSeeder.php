<?php

declare(strict_types=1);

namespace Modules\Inventory\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Inventory\Application\DTOs\CategoryDataDTO;
use Modules\Inventory\Application\DTOs\LocationDataDTO;
use Modules\Inventory\Application\Services\CategoryServiceInterface;
use Modules\Inventory\Application\Services\LocationServiceInterface;

/**
 * Example categories and locations for a development site, through the module's services and
 * skipping any name already there.
 */
final class DevelopmentSeeder extends Seeder
{
    private const array CATEGORIES = ['Material de juego', 'Mobiliario', 'Libros y manuales', 'Equipos'];

    /** @var array<string, string> name => description */
    private const array LOCATIONS = [
        'Local' => 'Sala principal de la asociación',
        'Armario' => 'Armario con llave de la sala principal',
        'Almacén' => 'Trastero del local',
    ];

    /**
     * The core's seeder runner calls run() without arguments: the services are resolved here
     */
    public function run(): void
    {
        // Demo data: the core runs every module seeder when the module is enabled, production
        // included, and the tests expect no categories or locations
        if (! app()->environment('local')) {
            return;
        }

        $categories = app(CategoryServiceInterface::class);
        $locations = app(LocationServiceInterface::class);

        foreach (self::CATEGORIES as $name) {
            if (! $categories->isNameTaken($name)) {
                $categories->create(new CategoryDataDTO($name));
            }
        }

        foreach (self::LOCATIONS as $name => $description) {
            if (! $locations->isNameTaken($name)) {
                $locations->create(new LocationDataDTO($name, $description));
            }
        }
    }
}

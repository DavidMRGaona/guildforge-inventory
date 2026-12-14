<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The tables of the categories and locations, as enabling the module leaves them: UUID keys,
 * names unique, and nothing seeded by the migrations.
 */
final class CatalogueTablesTest extends ModuleTestCase
{
    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    public function test_the_categories_table_has_its_columns_and_starts_empty(): void
    {
        $this->assertTrue(Schema::hasTable('inventory_categories'));
        $this->assertTrue(Schema::hasColumns('inventory_categories', ['id', 'name', 'sort', 'created_at', 'updated_at']));
        $this->assertSame(0, DB::table('inventory_categories')->count());
    }

    public function test_the_locations_table_has_its_columns_and_starts_empty(): void
    {
        $this->assertTrue(Schema::hasTable('inventory_locations'));
        $this->assertTrue(Schema::hasColumns('inventory_locations', ['id', 'name', 'description', 'sort', 'created_at', 'updated_at']));
        $this->assertSame(0, DB::table('inventory_locations')->count());
    }

    public function test_the_database_refuses_a_repeated_category_name(): void
    {
        $this->insert('inventory_categories', 'Mobiliario');

        $this->expectException(QueryException::class);

        $this->insert('inventory_categories', 'Mobiliario');
    }

    public function test_the_database_refuses_a_repeated_location_name(): void
    {
        $this->insert('inventory_locations', 'Armario');

        $this->expectException(QueryException::class);

        $this->insert('inventory_locations', 'Armario');
    }

    private function insert(string $table, string $name): void
    {
        DB::table($table)->insert([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'sort' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

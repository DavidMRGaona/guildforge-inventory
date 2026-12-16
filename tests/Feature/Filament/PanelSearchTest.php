<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Filament\AdminPanel;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The panel search (Cmd/Ctrl+K) finds the inventory (inventory#29): items by name or barcode with
 * their category and location, categories and locations by name, and whoever may only see the
 * inventory reaches each item through its list.
 */
final class PanelSearchTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use AssertsGlobalSearchConvention;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([
            InventoryItemResource::class,
            InventoryCategoryResource::class,
            InventoryLocationResource::class,
            InventoryClosingResource::class,
        ]);
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));
    }

    public function test_every_resource_says_how_the_panel_search_finds_it(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Inventory\\');
    }

    public function test_an_item_is_found_by_its_name_with_its_category_and_location(): void
    {
        $item = $this->anItem([
            'name' => 'Mesa plegable',
            'category_id' => $this->aCategory('Mobiliario')->id,
            'location_id' => $this->aLocation('Almacén')->id,
        ]);

        $result = $this->only($this->search('plegable'), InventoryItemResource::class);

        $this->assertSame('Mesa plegable', $this->title($result));
        $this->assertSame([
            InventoryItemResource::text('fields.category') => 'Mobiliario',
            InventoryItemResource::text('fields.location') => 'Almacén',
        ], $result->details);
        $this->assertSame(InventoryItemResource::getUrl('edit', ['record' => $item]), $result->url);
    }

    public function test_an_item_is_found_by_its_barcode(): void
    {
        $this->anItem(['name' => 'Carcassonne', 'barcode' => '4015566018112']);

        $this->assertSame(['Carcassonne'], $this->titles($this->search('4015566018112'), InventoryItemResource::class));
    }

    public function test_whoever_may_only_see_the_inventory_reaches_an_item_through_its_list(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));
        $this->anItem(['name' => 'Mesa plegable']);

        $result = $this->only($this->search('plegable'), InventoryItemResource::class);

        $this->assertSame(InventoryItemResource::getUrl('index', ['search' => 'Mesa plegable']), $result->url);
    }

    public function test_categories_and_locations_are_found_by_their_name(): void
    {
        $this->aCategory('Juegos de mesa');
        $this->aLocation('Armario de juegos');

        $results = $this->search('juegos');

        $this->assertSame(['Juegos de mesa'], $this->titles($results, InventoryCategoryResource::class));
        $this->assertSame(['Armario de juegos'], $this->titles($results, InventoryLocationResource::class));
    }

    public function test_group_headings_start_with_a_capital_letter(): void
    {
        $this->anItem(['name' => 'Mesa plegable']);

        $this->assertArrayHasKey('Bienes', $this->search('plegable'));
    }

    public function test_nobody_without_the_inventory_permissions_finds_it(): void
    {
        $this->actingAs($this->userWith('events.view_any'));
        $this->anItem(['name' => 'Mesa plegable']);

        $this->assertSame([], $this->titles($this->search('plegable'), InventoryItemResource::class));
    }

    /**
     * @return array<string, list<GlobalSearchResult>>
     */
    private function search(string $query): array
    {
        $provider = AdminPanel::get()->getGlobalSearchProvider();
        $this->assertNotNull($provider);
        $results = $provider->getResults($query);
        $this->assertNotNull($results);

        $groups = [];

        foreach ($results->getCategories() as $group => $groupResults) {
            $groups[(string) $group] = array_values(array_filter(
                $groupResults instanceof Collection ? $groupResults->all() : (array) $groupResults,
                static fn (mixed $result): bool => $result instanceof GlobalSearchResult,
            ));
        }

        return $groups;
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     * @param  class-string<InventoryItemResource|InventoryCategoryResource|InventoryLocationResource>  $resource
     * @return list<GlobalSearchResult>
     */
    private function group(array $results, string $resource): array
    {
        return $results[mb_ucfirst($resource::getPluralModelLabel())] ?? [];
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     * @param  class-string<InventoryItemResource|InventoryCategoryResource|InventoryLocationResource>  $resource
     * @return list<string>
     */
    private function titles(array $results, string $resource): array
    {
        return array_map($this->title(...), $this->group($results, $resource));
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     * @param  class-string<InventoryItemResource|InventoryCategoryResource|InventoryLocationResource>  $resource
     */
    private function only(array $results, string $resource): GlobalSearchResult
    {
        $group = $this->group($results, $resource);
        $this->assertCount(1, $group);

        return $group[0];
    }

    private function title(GlobalSearchResult $result): string
    {
        return $result->title instanceof Htmlable ? $result->title->toHtml() : $result->title;
    }
}

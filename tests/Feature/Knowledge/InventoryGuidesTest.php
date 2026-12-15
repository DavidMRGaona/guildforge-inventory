<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Knowledge;

use App\Application\Knowledge\Services\KnowledgeQueryServiceInterface;
use App\Domain\Knowledge\Enums\GuideAudience;
use App\Domain\Knowledge\ValueObjects\GuideId;
use App\Filament\Pages\KnowledgeBasePage;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\CreateInventoryCategory;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\EditInventoryCategory;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\ListInventoryCategories;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ListInventoryClosings;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ViewInventoryClosing;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\CreateInventoryLocation;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\EditInventoryLocation;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\ListInventoryLocations;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Who sees each of the module's guides, and the help button on its panel pages.
 */
final class InventoryGuidesTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryClosings;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    private const array GUIDES = [
        'inventory.panel.barcode',
        'inventory.panel.closings',
        'inventory.panel.import',
        'inventory.panel.items',
        'inventory.panel.overview',
    ];

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([
            InventoryItemResource::class,
            InventoryClosingResource::class,
            InventoryCategoryResource::class,
            InventoryLocationResource::class,
        ]);
        $this->artisanCommand('knowledge:sync')->assertSuccessful()->run();
    }

    public function test_an_admin_sees_every_guide_rendered_without_raw_markup(): void
    {
        $admin = UserModel::factory()->admin()->create();

        $this->assertSame(self::GUIDES, $this->visibleGuides($admin));
        foreach (self::GUIDES as $id) {
            $guide = $this->queries()->guide($admin, GuideAudience::Panel, GuideId::fromString($id));
            $this->assertNotNull($guide, $id);
            $this->assertStringNotContainsString('[[', $guide->html, $id);
            $this->assertStringNotContainsString('{{', $guide->html, $id);
            $this->assertStringNotContainsString('[!', $guide->html, $id);
        }
    }

    public function test_each_permission_shows_only_the_guides_for_what_it_allows(): void
    {
        $this->assertSame(
            ['inventory.panel.closings', 'inventory.panel.items', 'inventory.panel.overview'],
            $this->visibleGuides($this->userWith(InventoryPermissions::VIEW_ANY)),
        );
        $this->assertSame(
            ['inventory.panel.barcode', 'inventory.panel.import', 'inventory.panel.items', 'inventory.panel.overview'],
            $this->visibleGuides($this->userWith(InventoryPermissions::MANAGE)),
        );
        $this->assertSame(
            ['inventory.panel.closings', 'inventory.panel.overview'],
            $this->visibleGuides($this->userWith(InventoryPermissions::CLOSE)),
        );
        $this->assertSame([], $this->visibleGuides($this->userWith()));
    }

    public function test_the_panel_pages_open_their_guide(): void
    {
        $this->travelTo('2026-06-15 10:00:00');
        $this->actingAs(UserModel::factory()->admin()->create());
        $category = $this->aCategory();
        $location = $this->aLocation();
        $item = $this->anItem();
        $closing = $this->aClosing();

        $pages = [
            [ListInventoryItems::class, [], 'inventory.panel.items'],
            [CreateInventoryItem::class, [], 'inventory.panel.items'],
            [EditInventoryItem::class, ['record' => $item->getRouteKey()], 'inventory.panel.items'],
            [ListInventoryClosings::class, [], 'inventory.panel.closings'],
            [ViewInventoryClosing::class, ['record' => $closing->getRouteKey()], 'inventory.panel.closings'],
            [ListInventoryCategories::class, [], 'inventory.panel.overview'],
            [CreateInventoryCategory::class, [], 'inventory.panel.overview'],
            [EditInventoryCategory::class, ['record' => $category->getRouteKey()], 'inventory.panel.overview'],
            [ListInventoryLocations::class, [], 'inventory.panel.overview'],
            [CreateInventoryLocation::class, [], 'inventory.panel.overview'],
            [EditInventoryLocation::class, ['record' => $location->getRouteKey()], 'inventory.panel.overview'],
        ];

        foreach ($pages as [$page, $parameters, $guide]) {
            Livewire::test($page, $parameters)
                ->assertActionVisible('contextualHelp')
                ->assertActionHasUrl('contextualHelp', KnowledgeBasePage::getUrl(['guia' => $guide]));
        }
    }

    public function test_the_guides_sit_in_the_core_association_category(): void
    {
        $guide = $this->queries()->guide(UserModel::factory()->admin()->create(), GuideAudience::Panel, GuideId::fromString('inventory.panel.overview'));

        $this->assertNotNull($guide);
        $this->assertSame('association', $guide->category->id);
        $this->assertSame('Asociación', $guide->category->label);
    }

    public function test_whoever_may_only_close_gets_the_help_on_the_closings_pages(): void
    {
        $this->travelTo('2026-06-15 10:00:00');
        $this->aCategory();
        $this->aLocation();
        $this->anItem();
        $closing = $this->aClosing();
        $this->actingAs($this->userWith(InventoryPermissions::CLOSE));

        foreach ([[ListInventoryClosings::class, []], [ViewInventoryClosing::class, ['record' => $closing->getRouteKey()]]] as [$page, $parameters]) {
            Livewire::test($page, $parameters)
                ->assertActionHasUrl('contextualHelp', KnowledgeBasePage::getUrl(['guia' => 'inventory.panel.closings']));
        }
    }

    public function test_whoever_may_only_look_gets_the_help_on_the_catalogues(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        foreach ([ListInventoryCategories::class, ListInventoryLocations::class] as $page) {
            Livewire::test($page)
                ->assertActionHasUrl('contextualHelp', KnowledgeBasePage::getUrl(['guia' => 'inventory.panel.overview']));
        }
    }

    public function test_the_button_to_the_closings_shows_to_whoever_may_open_them(): void
    {
        $closings = 'href="'.InventoryClosingResource::getUrl('index', isAbsolute: false).'"';

        foreach ([InventoryPermissions::VIEW_ANY, InventoryPermissions::CLOSE] as $permission) {
            $this->assertStringContainsString($closings, $this->overviewHtml($this->userWith($permission)), $permission);
        }
        $this->assertStringNotContainsString($closings, $this->overviewHtml($this->userWith(InventoryPermissions::MANAGE)));
    }

    private function overviewHtml(UserModel $user): string
    {
        $guide = $this->queries()->guide($user, GuideAudience::Panel, GuideId::fromString('inventory.panel.overview'));
        $this->assertNotNull($guide);

        return $guide->html;
    }

    /**
     * @return list<string>
     */
    private function visibleGuides(UserModel $user): array
    {
        $ids = array_values(array_filter(
            $this->queries()->visibleIds($user, GuideAudience::Panel),
            static fn (string $id): bool => str_starts_with($id, 'inventory.'),
        ));
        sort($ids);

        return $ids;
    }

    private function queries(): KnowledgeQueryServiceInterface
    {
        return $this->app->make(KnowledgeQueryServiceInterface::class);
    }
}

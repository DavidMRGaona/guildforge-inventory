<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use Filament\Actions\Testing\TestAction;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\CreateInventoryLocation;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The free texts of the inventory are about goods: nothing looks for people in them, so the fields
 * where one could be named say not to (inventory#32).
 */
final class NoPeopleWarningTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class, InventoryLocationResource::class]);
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));
    }

    public function test_the_form_of_a_location_says_it_once_for_its_two_texts(): void
    {
        $this->assertSame(1, $this->warnings(Livewire::test(CreateInventoryLocation::class)));
    }

    public function test_the_encumbrances_and_notes_of_an_item_say_it(): void
    {
        $this->assertSame(2, $this->warnings(Livewire::test(CreateInventoryItem::class)));
    }

    #[DataProvider('movements')]
    public function test_the_note_of_a_movement_says_it(string $action): void
    {
        $this->aLocation();
        $this->aLocation('Almacén', 2);
        $item = $this->anItem();

        Livewire::test(ListInventoryItems::class)
            ->mountAction(TestAction::make($action)->table($item))
            ->assertMountedActionModalSee(__('inventory::messages.no_people'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function movements(): array
    {
        return ['retiring' => ['retire'], 'relocating' => ['relocate'], 'adjusting the count' => ['adjustCount']];
    }

    /**
     * @param  Testable<Component>  $page
     */
    private function warnings(Testable $page): int
    {
        return substr_count(html_entity_decode($page->html(), ENT_QUOTES), __('inventory::messages.no_people'));
    }
}

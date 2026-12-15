<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration\Media;

use App\Application\Media\Contracts\MediaUsageSourceInterface;
use App\Application\Media\Contracts\ReleasesMediaThroughCoreInterface;
use App\Application\Media\Contracts\ShowsMediaPreviews;
use App\Application\Media\Services\MediaSourceRegistryInterface;
use App\Domain\Media\ValueObjects\MediaFileId;
use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Filament\Media\InventoryItemPhotoMediaSource;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Media\ColumnSourceContractTests;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Fotos del inventario»: the shared contract of column sources, plus what is the inventory's own.
 * The source is hidden (inventory#24): its folder is never listed nor offered, and the module
 * deletes the photos itself; it still tells the core which files the items use.
 */
final class InventoryItemPhotoMediaSourceTest extends ModuleTestCase
{
    use ColumnSourceContractTests;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class]);
    }

    protected function source(): MediaUsageSourceInterface
    {
        return $this->app->make(InventoryItemPhotoMediaSource::class);
    }

    protected function makeRecord(?string $path, int $quantity = 2): Model
    {
        return $this->anItem(['image_public_id' => $path, 'quantity' => $quantity]);
    }

    protected function updatePermission(): string
    {
        return InventoryPermissions::MANAGE;
    }

    /**
     * No rich editor writes into the module's folder
     *
     * @return list<string>
     */
    protected function excludedSubfolders(): array
    {
        return [];
    }

    public function test_it_declares_its_type_label_and_folder(): void
    {
        $this->assertSame('inventory.items', $this->source()->type());
        $this->assertSame('Fotos del inventario', $this->source()->label());
        $this->assertSame(['inventory/'], $this->source()->folders());
    }

    /**
     * The contract's test expects a visible source: this one is hidden, checked just below
     */
    public function test_it_declares_its_excluded_subfolders_and_is_not_hidden(): void
    {
        $this->assertSame($this->excludedSubfolders(), $this->source()->excludedSubfolders());
    }

    public function test_its_photos_stay_out_of_the_media_library(): void
    {
        $this->assertTrue($this->source()->hidden());
        $this->assertContains('inventory/', $this->app->make(MediaSourceRegistryInterface::class)->hiddenFolders());
        // The module deletes its photos itself: the core never releases them, and shows none
        $this->assertNotInstanceOf(ReleasesMediaThroughCoreInterface::class, $this->source());
        $this->assertNotInstanceOf(ShowsMediaPreviews::class, $this->source());
    }

    public function test_a_library_image_an_item_chose_before_still_counts_as_used(): void
    {
        // Chosen from the media library before inventory#24: the library must keep it while an item uses it
        $this->makeRecord('events/2026/05/cartel.jpg');

        // The core asks every active source before deleting, hidden ones included
        $this->assertTrue($this->source()->usesFile(new MediaFileId('events/2026/05/cartel')));
    }

    public function test_a_usage_carries_the_item_name_and_role(): void
    {
        $item = $this->makeRecord('inventory/items/2026/06/a.jpg');

        $usage = $this->source()->usagesFor((string) $item->getKey())[0];

        $this->assertSame('Sillas plegables', $usage->title);
        $this->assertSame('Foto', $usage->role);
        $this->assertFalse($usage->hidden);
    }

    public function test_a_retired_item_still_uses_its_photo(): void
    {
        $this->makeRecord('inventory/items/2026/06/a.jpg', quantity: 0);

        $this->assertTrue($this->source()->usesFile(new MediaFileId('inventory/items/2026/06/a')));
        $this->assertCount(1, iterator_to_array($this->source()->usages(), false));
    }

    public function test_seeing_the_inventory_alone_gives_no_edit_link(): void
    {
        $item = $this->makeRecord('inventory/items/2026/06/a.jpg');

        $this->assertNull($this->source()->editUrl((string) $item->getKey(), $this->editorWithPermissions([InventoryPermissions::VIEW_ANY])));
        $this->assertStringEndsWith('/edit', (string) $this->source()->editUrl((string) $item->getKey(), $this->editorWithPermissions([InventoryPermissions::MANAGE])));
    }

    public function test_the_module_registers_the_source_once(): void
    {
        $types = [];
        foreach ($this->app->make(MediaSourceRegistryInterface::class)->sources() as $source) {
            $types[] = $source->type();
        }

        $this->assertSame(1, count(array_keys($types, 'inventory.items', true)));
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use Filament\Forms\Components\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The «Foto» field (inventory#22): the browser shrinks a phone photo before sending it, but the server
 * never relies on that and keeps checking the type and the 5 MB limit of what arrives.
 */
final class ItemPhotoFieldTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private InventoryCategoryModel $category;

    private InventoryLocationModel $location;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('images');
        $this->registerOnAdminPanel([InventoryItemResource::class]);
        $this->category = $this->aCategory();
        $this->location = $this->aLocation();
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));
    }

    public function test_the_browser_shrinks_the_photo_when_adding_an_item(): void
    {
        Livewire::test(CreateInventoryItem::class)
            ->assertFormFieldExists('image_public_id', $this->shrinksInTheBrowser(...));
    }

    public function test_the_browser_shrinks_the_photo_when_editing_an_item(): void
    {
        $item = $this->anItem();

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->assertFormFieldExists('image_public_id', $this->shrinksInTheBrowser(...));
    }

    public function test_a_photo_over_five_megabytes_is_still_refused_by_the_server(): void
    {
        Livewire::test(CreateInventoryItem::class)
            ->fillForm([...$this->validItem(), 'image_public_id' => UploadedFile::fake()->image('movil.jpg', 400, 400)->size(5121)])
            ->call('create')
            ->assertHasFormErrors(['image_public_id']);

        $this->assertSame([], Storage::disk('images')->allFiles());
    }

    public function test_a_photo_of_five_megabytes_is_accepted(): void
    {
        Livewire::test(CreateInventoryItem::class)
            ->fillForm([...$this->validItem(), 'image_public_id' => UploadedFile::fake()->image('movil.jpg', 400, 400)->size(5120)])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertCount(1, Storage::disk('images')->allFiles());
    }

    public function test_a_type_other_than_jpeg_png_or_webp_is_still_refused_by_the_server(): void
    {
        Livewire::test(CreateInventoryItem::class)
            ->fillForm([...$this->validItem(), 'image_public_id' => UploadedFile::fake()->image('foto.gif', 100, 100)])
            ->call('create')
            ->assertHasFormErrors(['image_public_id']);

        $this->assertSame([], Storage::disk('images')->allFiles());
    }

    private function shrinksInTheBrowser(FileUpload $field): bool
    {
        return $field->getAutomaticallyResizeImagesMode() === 'contain'
            && (int) $field->getAutomaticallyResizeImagesWidth() === 2000
            && (int) $field->getAutomaticallyResizeImagesHeight() === 2000
            && $field->shouldAutomaticallyUpscaleImagesWhenResizing() === false
            // FilePond checks `maxFileSize` on the original file, before shrinking it: the limit lives on the server only
            // (the server's 5 MB rule is checked by the two upload tests below)
            && $field->getMaxSize() === null;
    }

    /**
     * @return array<string, mixed>
     */
    private function validItem(): array
    {
        return [
            'name' => 'Mesa plegable',
            'category_id' => $this->category->id,
            'location_id' => $this->location->id,
            'initial_quantity' => 1,
            'condition' => 'good',
            'acquisition_type' => 'donation',
        ];
    }
}

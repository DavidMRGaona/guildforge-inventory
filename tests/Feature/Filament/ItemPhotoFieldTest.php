<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Filament\Forms\Components\MediaLibraryPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Mockery\MockInterface;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\DTOs\ItemDetailsDTO;
use Modules\Inventory\Application\DTOs\NewItemDTO;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Services\ItemService;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The «Foto» field (inventory#22): the browser shrinks a phone photo before sending it, but the server
 * never relies on that and keeps checking the type and the 5 MB limit of what arrives. The photo is
 * uploaded or copied by «Código de barras», never chosen from the media library (inventory#24), and
 * the one it replaces or that is taken away is deleted.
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

    public function test_the_field_offers_no_choice_from_the_media_library(): void
    {
        $item = $this->anItem();

        Livewire::test(CreateInventoryItem::class)
            ->assertFormFieldExists('image_public_id', $this->offersNoLibrary(...));
        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->assertFormFieldExists('image_public_id', $this->offersNoLibrary(...));
    }

    public function test_an_image_of_the_media_library_cannot_be_put_in_the_field(): void
    {
        Storage::disk('images')->put('events/2026/05/cartel.jpg', 'jpeg');

        // Written into the field as «Elegir de la biblioteca» used to
        Livewire::test(CreateInventoryItem::class)
            ->fillForm([...$this->validItem(), 'image_public_id' => ['chosen' => 'events/2026/05/cartel.jpg']])
            ->call('create')
            ->assertHasFormErrors(['image_public_id']);

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_a_photo_chosen_from_the_library_before_is_kept_when_saving(): void
    {
        Storage::disk('images')->put('events/2026/05/cartel.jpg', 'jpeg');
        $item = $this->anItem(['image_public_id' => 'events/2026/05/cartel.jpg']);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->fillForm(['name' => 'Otro nombre'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('events/2026/05/cartel.jpg', $item->refresh()->image_public_id);
        Storage::disk('images')->assertExists('events/2026/05/cartel.jpg');
    }

    public function test_uploading_another_photo_deletes_the_one_it_replaces(): void
    {
        Storage::disk('images')->put('inventory/items/2026/06/a.jpg', 'jpeg');
        $item = $this->anItem(['image_public_id' => 'inventory/items/2026/06/a.jpg']);

        // The field holds one photo: the old one is taken out as the new one goes in, as FilePond does
        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->set('data.image_public_id', [])
            ->fillForm(['image_public_id' => UploadedFile::fake()->image('nueva.jpg', 400, 400)])
            ->call('save')
            ->assertHasNoFormErrors();

        Storage::disk('images')->assertMissing('inventory/items/2026/06/a.jpg');
        $this->assertSame([(string) $item->refresh()->image_public_id], Storage::disk('images')->allFiles());
    }

    public function test_taking_the_photo_away_deletes_it(): void
    {
        Storage::disk('images')->put('inventory/items/2026/06/a.jpg', 'jpeg');
        $item = $this->anItem(['image_public_id' => 'inventory/items/2026/06/a.jpg']);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->fillForm(['image_public_id' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($item->refresh()->image_public_id);
        Storage::disk('images')->assertMissing('inventory/items/2026/06/a.jpg');
    }

    public function test_a_photo_uploaded_for_an_item_the_service_refuses_is_deleted_and_can_be_sent_again(): void
    {
        $this->refuseTheFirstSave();

        $form = Livewire::test(CreateInventoryItem::class)
            ->fillForm([...$this->validItem(), 'image_public_id' => UploadedFile::fake()->image('movil.jpg', 400, 400)])
            ->call('create')
            ->assertNotified(InventoryItemResource::text('photo.discarded_title'));

        // Stored by the field before the service refused: nothing is left behind, and the field is empty again
        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame([], Storage::disk('images')->allFiles());
        $form->assertSet('data.image_public_id', []);

        $form->fillForm(['image_public_id' => UploadedFile::fake()->image('movil.jpg', 400, 400)])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = InventoryItemModel::query()->sole();
        $this->assertSame([(string) $item->image_public_id], Storage::disk('images')->allFiles());
    }

    public function test_a_photo_uploaded_for_a_correction_the_service_refuses_is_deleted_and_the_old_one_kept(): void
    {
        Storage::disk('images')->put('inventory/items/2026/06/a.jpg', 'jpeg');
        $item = $this->anItem(['image_public_id' => 'inventory/items/2026/06/a.jpg']);
        $this->refuseTheFirstSave();

        $form = Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->set('data.image_public_id', [])
            ->fillForm(['image_public_id' => UploadedFile::fake()->image('nueva.jpg', 400, 400)])
            ->call('save')
            ->assertNotified(InventoryItemResource::text('photo.discarded_title'));

        $this->assertSame(['inventory/items/2026/06/a.jpg'], Storage::disk('images')->allFiles());
        $this->assertSame('inventory/items/2026/06/a.jpg', $item->refresh()->image_public_id);

        // The field holds the item's own photo again: saving it does not count as tampering
        $form->fillForm(['name' => 'Otro nombre'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Otro nombre', $item->refresh()->name);
        $this->assertSame(['inventory/items/2026/06/a.jpg'], Storage::disk('images')->allFiles());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pathsNeverCopied(): array
    {
        return [
            'another item\'s photo' => ['inventory/items/2026/06/otra.jpg'],
            'an image of another folder' => ['events/2026/05/cartel.jpg'],
        ];
    }

    #[DataProvider('pathsNeverCopied')]
    public function test_a_path_the_server_did_not_copy_is_refused_when_correcting(string $path): void
    {
        Storage::disk('images')->put($path, 'jpeg');
        $this->anItem(['image_public_id' => 'inventory/items/2026/06/otra.jpg']);
        $item = $this->anItem(['name' => 'Mesa']);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->set('data.image_public_id', ['forged' => $path])
            ->call('save')
            ->assertHasFormErrors(['image_public_id']);

        $this->assertNull($item->refresh()->image_public_id);
    }

    public function test_a_form_left_open_never_saves_back_a_deleted_photo_nor_deletes_the_new_one(): void
    {
        Storage::disk('images')->put('inventory/items/2026/06/p.jpg', 'jpeg');
        $item = $this->anItem(['image_public_id' => 'inventory/items/2026/06/p.jpg']);
        // Opened before the photo is replaced elsewhere
        $stale = Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()]);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->set('data.image_public_id', [])
            ->fillForm(['image_public_id' => UploadedFile::fake()->image('q.jpg', 400, 400)])
            ->call('save')
            ->assertHasNoFormErrors();
        $replacement = (string) $item->refresh()->image_public_id;
        Storage::disk('images')->assertMissing('inventory/items/2026/06/p.jpg');

        $stale->fillForm(['name' => 'Otro nombre'])->call('save');

        $this->assertSame($replacement, $item->refresh()->image_public_id);
        Storage::disk('images')->assertExists($replacement);
    }

    /**
     * The service refuses the first save, as when the category is deleted meanwhile, and saves the
     * next one as it would
     */
    private function refuseTheFirstSave(): void
    {
        $real = $this->app->make(ItemService::class);
        $refused = false;

        $this->mock(ItemServiceInterface::class, static function (MockInterface $mock) use ($real, &$refused): void {
            $mock->shouldReceive('create')->andReturnUsing(static function (NewItemDTO $data, ?string $actorId) use ($real, &$refused): InventoryItem {
                if (! $refused) {
                    $refused = true;

                    throw new InvalidArgumentException('refused');
                }

                return $real->create($data, $actorId);
            });
            $mock->shouldReceive('update')->andReturnUsing(static function (string $id, ItemDetailsDTO $data, ?string $actorId) use ($real, &$refused): InventoryItem {
                if (! $refused) {
                    $refused = true;

                    throw new InvalidArgumentException('refused');
                }

                return $real->update($id, $data, $actorId);
            });
            $mock->shouldReceive('isInAnyClosing')->andReturn(false);
        });
    }

    private function offersNoLibrary(FileUpload $field): bool
    {
        $names = array_map(static fn (Action $action): ?string => $action->getName(), $field->getHintActions());

        return ! in_array(MediaLibraryPicker::ACTION, $names, true);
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

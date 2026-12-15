<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Application\Modules\Services\ModulePanelScriptsInterface;
use App\Filament\Impersonation\ReadsOnly;
use App\Infrastructure\Modules\Services\ModulePanelScripts;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\Services\BarcodeLookupInterface;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Filament\Support\BarcodeScannerAsset;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\InventoryServiceProvider;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\Filament\AdminPanel;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Código de barras» on the item form: read with the camera or typed, it offers what an item
 * with the same code holds or what Open Library says of a book; everything stays editable and a
 * failure never stops the item from being added. The camera is open on these two pages only.
 */
final class ItemBarcodeFormTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private const string CLOSED = 'camera=(), microphone=(), geolocation=(self)';

    private const string OPEN = 'camera=(self), microphone=(), geolocation=(self)';

    private const string ISBN = '9788445071793';

    private InventoryCategoryModel $category;

    private InventoryLocationModel $location;

    private UserModel $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class]);
        Http::preventStrayRequests();
        Storage::fake('images');
        $this->travelTo('2026-12-15 10:00:00');
        $this->category = $this->aCategory();
        $this->location = $this->aLocation();
        $this->manager = $this->userWith(InventoryPermissions::MANAGE);
        $this->actingAs($this->manager);
    }

    public function test_the_camera_opens_on_the_create_and_edit_pages_only(): void
    {
        $this->registerWithPanelMiddleware();
        $item = $this->anItem();

        $this->get(InventoryItemResource::getUrl('create'))
            ->assertOk()
            ->assertHeader('Permissions-Policy', self::OPEN);
        $this->get(InventoryItemResource::getUrl('edit', ['record' => $item]))
            ->assertOk()
            ->assertHeader('Permissions-Policy', self::OPEN);
        $this->get(InventoryItemResource::getUrl('index'))
            ->assertOk()
            ->assertHeader('Permissions-Policy', self::CLOSED);
    }

    public function test_the_scanner_script_is_declared_for_the_create_and_edit_pages_only(): void
    {
        $provider = new InventoryServiceProvider($this->app);
        $scripts = $provider->registerPanelScripts();

        $this->assertCount(1, $scripts);
        $this->assertSame('resources/js/panel/barcodeScanner.ts', $scripts[0]->entry);
        $this->assertSame([CreateInventoryItem::class, EditInventoryItem::class], $scripts[0]->pages);
        $this->assertFileExists(dirname(__DIR__, 3).'/'.$scripts[0]->entry);
    }

    public function test_the_core_loads_the_scanner_on_the_create_and_edit_pages_only(): void
    {
        $this->registerWithPanelMiddleware();
        $item = $this->anItem();

        $builds = sys_get_temp_dir().'/inventory-builds-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($builds.'/inventory');
        $this->beforeApplicationDestroyed(static fn (): bool => File::deleteDirectory($builds));
        File::put($builds.'/inventory/manifest.json', (string) json_encode([
            'resources/js/panel/barcodeScanner.ts' => ['file' => 'assets/abc12345.js', 'isEntry' => true],
        ]));

        // The core's own registry, over a build of the test's own: the real one is never read
        $scripts = new ModulePanelScripts($builds, $builds.'/hot');
        $scripts->register('inventory', (new InventoryServiceProvider($this->app))->registerPanelScripts());
        $this->app->instance(ModulePanelScriptsInterface::class, $scripts);

        $tag = '<script type="module" src="/build/modules/inventory/assets/abc12345.js"></script>';

        foreach ([InventoryItemResource::getUrl('create'), InventoryItemResource::getUrl('edit', ['record' => $item])] as $url) {
            $html = (string) $this->get($url)->assertOk()->assertSee($tag, escape: false)->getContent();
            $this->assertSame(1, substr_count($html, $tag));
        }

        $this->get(InventoryItemResource::getUrl('index'))
            ->assertOk()
            ->assertDontSee('/build/modules/inventory/', escape: false);
    }

    public function test_the_field_carries_the_texts_the_dialog_needs_escaped_once(): void
    {
        $this->registerWithPanelMiddleware();
        $awkward = 'a "b" <c> & d\'e';
        foreach (['es', 'en'] as $locale) {
            app('translator')->addLines(['messages.items.barcode.scanner.title' => $awkward], $locale, 'inventory');
        }

        $html = $this->get(InventoryItemResource::getUrl('create'))->assertOk()->getContent();
        $this->assertIsString($html);
        $this->assertSame(1, preg_match('/<input[^>]*data-inventory-barcode-scanner="([^"]*)"/', $html, $matches));

        $texts = json_decode(html_entity_decode($matches[1]), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($texts);
        $this->assertSame($awkward, $texts['title']);
        $this->assertEqualsCanonicalizing(
            ['title', 'hint', 'close', 'insecure', 'unsupported', 'denied', 'no_camera', 'failed'],
            array_keys($texts),
        );
    }

    public function test_the_click_handler_reports_a_scanner_that_cannot_start(): void
    {
        $handler = BarcodeScannerAsset::clickHandler();

        $this->assertStringContainsString('.catch(() => $wire.scannerUnavailable())', $handler);
        $this->assertStringContainsString(': $wire.scannerUnavailable()', $handler);
    }

    public function test_a_typed_code_is_kept_in_its_normal_form(): void
    {
        Http::fake(['https://openlibrary.org/*' => Http::response([])]);

        $this->createForm()
            ->set('data.barcode', '0-306-40615-2')
            ->assertSet('data.barcode', '9780306406157')
            ->assertNotified(InventoryItemResource::text('barcode.not_found_title'))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('9780306406157', InventoryItemModel::query()->sole()->barcode);
    }

    public function test_a_malformed_code_is_a_field_error_and_saves_nothing(): void
    {
        Http::fake();

        $this->createForm()
            ->set('data.barcode', '9788445071794')
            ->assertHasErrors(['data.barcode'])
            ->call('create')
            ->assertHasFormErrors(['barcode']);

        $this->assertSame(0, InventoryItemModel::query()->count());
        Http::assertNothingSent();
    }

    public function test_the_data_of_an_item_with_the_same_code_is_offered_and_copied_with_its_photo(): void
    {
        Http::fake();
        $other = $this->aCategory('Libros', 2);
        $this->anItem([
            'name' => 'Manual del jugador',
            'description' => 'Tapa dura',
            'category_id' => $other->id,
            'barcode' => self::ISBN,
            'image_public_id' => 'inventory/items/2026/06/manual.jpg',
        ]);

        $form = Livewire::test(CreateInventoryItem::class)
            ->call('lookUpBarcode', '978-84-450-7179-3')
            ->assertSet('data.barcode', self::ISBN)
            ->assertActionMounted('fillFromBarcode')
            ->call('callMountedAction')
            ->assertFormSet(['name' => 'Manual del jugador', 'description' => 'Tapa dura', 'category_id' => $other->id]);

        $form->fillForm(['location_id' => $this->location->id, 'initial_quantity' => 1])
            ->call('create')
            ->assertHasNoFormErrors();

        $copy = InventoryItemModel::query()->latest('id')->firstOrFail();
        $this->assertSame('Manual del jugador', $copy->name);
        $this->assertSame(self::ISBN, $copy->barcode);
        $this->assertSame('inventory/items/2026/06/manual.jpg', $copy->image_public_id);
        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('images')->allFiles());
    }

    public function test_declining_the_offer_keeps_the_form_as_it_was(): void
    {
        Http::fake();
        $this->anItem(['name' => 'Manual del jugador', 'barcode' => self::ISBN]);

        $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->assertActionMounted('fillFromBarcode')
            ->call('unmountAction')
            ->assertFormSet(['name' => 'Escrito a mano', 'barcode' => self::ISBN]);
    }

    public function test_a_book_fills_name_and_description_and_its_cover_comes_only_when_saving(): void
    {
        $this->fakeOpenLibrary();

        $form = $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->assertActionMounted('fillFromBarcode')
            ->call('callMountedAction')
            ->assertFormSet([
                'name' => 'Manual del jugador',
                'description' => "Autoría: Ana Autora, Beto Autor\nEditorial: Editorial Ejemplo",
            ]);

        // Nothing uploaded while the form is open: a form left unsaved leaves nothing behind
        $this->assertSame([], Storage::disk('images')->allFiles());

        $form->call('create')->assertHasNoFormErrors();

        $item = InventoryItemModel::query()->sole();
        $this->assertMatchesRegularExpression('#^inventory/items/2026/12/[0-9a-f-]{36}\.jpg$#D', (string) $item->image_public_id);
        Storage::disk('images')->assertExists((string) $item->image_public_id);
    }

    public function test_what_a_book_filled_stays_editable_and_a_photo_already_there_wins_over_the_cover(): void
    {
        $this->fakeOpenLibrary();
        // The upload field keeps a stored photo only when the file is there
        Storage::disk('images')->put('inventory/items/2026/06/mia.jpg', 'foto');
        $item = $this->anItem(['name' => 'Antiguo', 'image_public_id' => 'inventory/items/2026/06/mia.jpg']);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->call('lookUpBarcode', self::ISBN)
            ->call('callMountedAction')
            ->assertFormSet(['name' => 'Manual del jugador'])
            ->fillForm(['name' => 'Mi manual'])
            ->call('save')
            ->assertHasNoFormErrors();

        $item->refresh();
        $this->assertSame('Mi manual', $item->name);
        $this->assertSame(self::ISBN, $item->barcode);
        $this->assertSame('inventory/items/2026/06/mia.jpg', $item->image_public_id);
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'covers.openlibrary.org'));
    }

    public function test_a_copied_photo_no_item_uses_any_more_is_dropped_when_saving(): void
    {
        Http::fake();
        $other = $this->anItem(['name' => 'Manual del jugador', 'barcode' => self::ISBN, 'image_public_id' => 'inventory/items/2026/06/manual.jpg']);

        $form = $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->call('callMountedAction');
        // The other item lets go of the photo while the form is open: its file may be gone
        $other->update(['image_public_id' => null]);

        $form->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified(InventoryItemResource::text('barcode.copied_photo_gone_title'));

        $copy = InventoryItemModel::query()->whereKeyNot($other->id)->sole();
        $this->assertSame('Manual del jugador', $copy->name);
        $this->assertNull($copy->image_public_id);
    }

    public function test_a_copied_photo_another_item_still_uses_is_kept(): void
    {
        Http::fake();
        $first = $this->anItem(['barcode' => self::ISBN, 'image_public_id' => 'inventory/items/2026/06/manual.jpg']);
        $this->anItem(['barcode' => self::ISBN, 'image_public_id' => 'inventory/items/2026/06/manual.jpg']);

        $form = $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->call('callMountedAction');
        $first->delete();

        $form->call('create')
            ->assertHasNoFormErrors()
            ->assertNotNotified(InventoryItemResource::text('barcode.copied_photo_gone_title'));

        $this->assertSame('inventory/items/2026/06/manual.jpg', InventoryItemModel::query()->latest('id')->firstOrFail()->image_public_id);
    }

    public function test_a_copied_photo_taken_away_from_one_item_stays_with_the_other(): void
    {
        Http::fake();
        Storage::disk('images')->put('inventory/items/2026/06/manual.jpg', 'jpeg');
        $this->anItem(['name' => 'Manual del jugador', 'barcode' => self::ISBN, 'image_public_id' => 'inventory/items/2026/06/manual.jpg']);
        $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->call('callMountedAction')
            ->call('create')
            ->assertHasNoFormErrors();
        $copy = InventoryItemModel::query()->latest('id')->firstOrFail();
        $this->assertSame('inventory/items/2026/06/manual.jpg', $copy->image_public_id);

        Livewire::test(EditInventoryItem::class, ['record' => $copy->getKey()])
            ->fillForm(['image_public_id' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($copy->refresh()->image_public_id);
        Storage::disk('images')->assertExists('inventory/items/2026/06/manual.jpg');
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function serverOnlyProperties(): array
    {
        return [
            'the copied photo' => ['copiedBarcodePhoto', 'inventory/items/2026/06/otra.jpg'],
            'what the code found' => ['barcodeSuggestion', ['kind' => 'item', 'itemId' => 'x', 'name' => 'x']],
            'fetching the cover' => ['fetchBookCover', true],
        ];
    }

    #[DataProvider('serverOnlyProperties')]
    public function test_what_only_the_server_sets_cannot_be_forged(string $property, mixed $value): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->createForm()->set($property, $value);
    }

    public function test_looking_up_a_code_and_saying_the_scanner_is_missing_only_read(): void
    {
        // A read-only impersonation lets them through, as it lets typing in the field through
        foreach (['lookUpBarcode', 'scannerUnavailable'] as $method) {
            $this->assertNotSame([], (new ReflectionMethod(CreateInventoryItem::class, $method))->getAttributes(ReadsOnly::class), $method);
        }
    }

    public function test_a_photo_path_the_server_did_not_copy_is_still_refused(): void
    {
        Http::fake();
        $this->anItem(['barcode' => self::ISBN, 'image_public_id' => 'inventory/items/2026/06/manual.jpg']);

        $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->call('callMountedAction')
            // Another item's photo, forged into the field instead of the one copied
            ->set('data.image_public_id', ['forged' => 'inventory/items/2026/06/otra.jpg'])
            ->call('create')
            ->assertHasFormErrors(['image_public_id']);

        $this->assertSame(1, InventoryItemModel::query()->count());
    }

    public function test_a_cover_that_cannot_be_fetched_only_says_so(): void
    {
        Http::fake([
            'https://openlibrary.org/*' => Http::response(['ISBN:'.self::ISBN => ['title' => 'Manual del jugador']]),
            'https://covers.openlibrary.org/*' => Http::response('<html></html>', 200),
        ]);

        $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->call('callMountedAction')
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified(InventoryItemResource::text('barcode.cover_failed_title'));

        $this->assertNull(InventoryItemModel::query()->sole()->image_public_id);
    }

    public function test_open_library_failing_never_stops_the_item_from_being_added(): void
    {
        Http::fake(['https://openlibrary.org/*' => Http::response('', 503)]);

        $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->assertNotified(InventoryItemResource::text('barcode.unavailable_title'))
            ->assertActionNotMounted('fillFromBarcode')
            ->call('create')
            ->assertHasNoFormErrors();

        $item = InventoryItemModel::query()->sole();
        $this->assertSame('Escrito a mano', $item->name);
        $this->assertSame(self::ISBN, $item->barcode);
    }

    public function test_too_many_lookups_only_say_so(): void
    {
        Http::fake();

        for ($i = 0; $i < BarcodeLookupInterface::MAX_PER_MINUTE; $i++) {
            app(BarcodeLookupInterface::class)->lookUp('8436990364051', (string) $this->manager->id);
        }

        $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->assertNotified(InventoryItemResource::text('barcode.limited_title'))
            ->assertSet('data.barcode', self::ISBN);

        Http::assertNothingSent();
    }

    public function test_a_save_that_fails_after_fetching_the_cover_deletes_it(): void
    {
        $this->fakeOpenLibrary();

        $this->mock(ItemServiceInterface::class, static function (MockInterface $mock): void {
            // Refused by the service after the form validated, as a category deleted meanwhile is
            $mock->shouldReceive('create')->andThrow(new InvalidArgumentException('refused'));
        });

        $this->createForm()
            ->call('lookUpBarcode', self::ISBN)
            ->call('callMountedAction')
            ->call('create')
            ->assertNotified(InventoryItemResource::text('validation.not_saved'));

        $this->assertSame(0, InventoryItemModel::query()->count());
        // Fetched, then deleted again: nothing is left behind
        Http::assertSent(static fn (Request $request): bool => str_starts_with($request->url(), 'https://covers.openlibrary.org/'));
        $this->assertSame([], Storage::disk('images')->allFiles());
    }

    public function test_the_item_being_edited_is_never_offered_to_itself(): void
    {
        Http::fake(['https://openlibrary.org/*' => Http::response([])]);
        $item = $this->anItem(['barcode' => '8436990364051']);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->call('lookUpBarcode', '8436990364051')
            ->assertActionNotMounted('fillFromBarcode')
            ->assertNotified(InventoryItemResource::text('barcode.not_found_title'));
    }

    public function test_a_scanner_that_cannot_load_only_says_so(): void
    {
        $this->createForm()
            ->call('scannerUnavailable')
            ->assertNotified(InventoryItemResource::text('barcode.scanner_unavailable_title'));
    }

    public function test_seeing_the_inventory_alone_neither_looks_up_nor_writes(): void
    {
        Http::fake();
        $item = $this->anItem(['name' => 'Original', 'barcode' => self::ISBN]);
        $viewer = $this->userWith(InventoryPermissions::VIEW_ANY);

        $this->actingAs($viewer);
        Livewire::test(CreateInventoryItem::class)->assertForbidden();
        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])->assertForbidden();

        // A page opened while managing, called after the permission is gone
        $this->actingAs($this->manager);
        $create = Livewire::test(CreateInventoryItem::class);
        $edit = Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()]);
        $this->actingAs($viewer);

        $create->call('lookUpBarcode', self::ISBN)->assertForbidden();
        $edit->call('lookUpBarcode', self::ISBN)->assertForbidden();
        Http::assertNothingSent();
        $this->assertSame('Original', $item->refresh()->name);
        $this->assertSame(1, InventoryItemModel::query()->count());
    }

    /**
     * The create page with what a person would have typed before reading the code
     *
     * @return Testable<CreateInventoryItem>
     */
    private function createForm(): Testable
    {
        return Livewire::test(CreateInventoryItem::class)->fillForm([
            'name' => 'Escrito a mano',
            'category_id' => $this->category->id,
            'location_id' => $this->location->id,
            'initial_quantity' => 1,
        ]);
    }

    private function fakeOpenLibrary(): void
    {
        $image = imagecreatetruecolor(8, 12);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        Http::fake([
            'https://openlibrary.org/*' => Http::response(['ISBN:'.self::ISBN => [
                'title' => 'Manual del jugador',
                'authors' => [['name' => 'Ana Autora'], ['name' => 'Beto Autor']],
                'publishers' => [['name' => 'Editorial Ejemplo']],
            ]]),
            'https://covers.openlibrary.org/*' => Http::response('', 302, ['Location' => 'https://archive.org/download/a/b-L.jpg']),
            'https://archive.org/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']),
        ]);
    }

    /**
     * The resource's routes again, inside the panel's own middleware, as the panel registers them
     */
    private function registerWithPanelMiddleware(): void
    {
        $panel = AdminPanel::get();

        Route::middleware($panel->getMiddleware())
            ->prefix($panel->getPath())
            ->name("filament.{$panel->getId()}.")
            ->group(static function () use ($panel): void {
                Route::middleware($panel->getAuthMiddleware())
                    ->group(static fn () => InventoryItemResource::registerRoutes($panel));
            });

        Route::getRoutes()->refreshNameLookups();
    }
}

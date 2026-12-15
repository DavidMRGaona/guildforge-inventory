<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Media\Contracts\MediaUsageSourceInterface;
use App\Application\Media\Services\MediaSourceRegistryInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Infrastructure\Services\InventoryPhotoFiles;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The module deletes the photos its items let go of (inventory#24): its folder is hidden from the
 * media library, so the core never does. Only after the commit, only under the module's folder,
 * only once no item and no other media source uses the file (the folder was offered for reuse
 * before), never while impersonating, and never at the cost of the save.
 */
final class InventoryPhotoFilesTest extends ModuleTestCase
{
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private const string PHOTO = 'inventory/items/2026/06/a.jpg';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('images');
    }

    public function test_a_photo_no_item_uses_is_deleted(): void
    {
        Storage::disk('images')->put(self::PHOTO, 'jpeg');

        $this->photos()->deleteWhenUnused(self::PHOTO);

        Storage::disk('images')->assertMissing(self::PHOTO);
    }

    public function test_a_photo_an_item_still_uses_is_kept(): void
    {
        Storage::disk('images')->put(self::PHOTO, 'jpeg');
        $this->anItem(['image_public_id' => self::PHOTO]);

        $this->photos()->deleteWhenUnused(self::PHOTO);

        Storage::disk('images')->assertExists(self::PHOTO);
    }

    public function test_a_photo_another_media_source_uses_is_kept(): void
    {
        // Chosen for an event from the media library while the inventory folder was offered there
        Storage::disk('images')->put(self::PHOTO, 'jpeg');
        EventModel::factory()->create(['image_public_id' => self::PHOTO]);

        $this->photos()->deleteWhenUnused(self::PHOTO);

        Storage::disk('images')->assertExists(self::PHOTO);
    }

    public function test_a_media_source_that_cannot_answer_keeps_the_photo(): void
    {
        Storage::disk('images')->put(self::PHOTO, 'jpeg');
        $source = Mockery::mock(MediaUsageSourceInterface::class);
        $source->shouldReceive('usesFile')->andThrow(new RuntimeException('The table is gone'));
        $registry = Mockery::mock(MediaSourceRegistryInterface::class);
        $registry->shouldReceive('unresolved')->andReturn([]);
        $registry->shouldReceive('sources')->andReturn([$source]);
        $this->app->instance(MediaSourceRegistryInterface::class, $registry);
        $log = Log::spy();

        $this->photos()->deleteWhenUnused(self::PHOTO);

        Storage::disk('images')->assertExists(self::PHOTO);
        $log->shouldHaveReceived('warning')->once()->withArgs(
            static fn (string $message, array $context): bool => $context === ['path' => self::PHOTO, 'exception' => RuntimeException::class],
        );
    }

    public function test_a_media_source_that_cannot_be_built_keeps_the_photo(): void
    {
        Storage::disk('images')->put(self::PHOTO, 'jpeg');
        $registry = Mockery::mock(MediaSourceRegistryInterface::class);
        // It cannot be asked whether it uses the file
        $registry->shouldReceive('unresolved')->andReturn([self::class]);
        $registry->shouldReceive('sources')->andReturn([]);
        $this->app->instance(MediaSourceRegistryInterface::class, $registry);

        $this->photos()->deleteWhenUnused(self::PHOTO);

        Storage::disk('images')->assertExists(self::PHOTO);
    }

    public function test_it_waits_for_the_commit_and_looks_again_then(): void
    {
        Storage::disk('images')->put(self::PHOTO, 'jpeg');
        $item = $this->anItem(['image_public_id' => self::PHOTO]);

        DB::transaction(function () use ($item): void {
            $this->photos()->deleteWhenUnused(self::PHOTO);
            // Still there while the transaction is open
            Storage::disk('images')->assertExists(self::PHOTO);
            $item->update(['image_public_id' => null]);
        });

        Storage::disk('images')->assertMissing(self::PHOTO);
    }

    public function test_nothing_is_deleted_when_the_transaction_is_rolled_back(): void
    {
        Storage::disk('images')->put(self::PHOTO, 'jpeg');

        try {
            DB::transaction(function (): void {
                $this->photos()->deleteWhenUnused(self::PHOTO);

                throw new RuntimeException('The save failed');
            });
        } catch (RuntimeException) {
        }

        Storage::disk('images')->assertExists(self::PHOTO);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pathsOutsideTheModule(): array
    {
        return [
            'an event image chosen from the library' => ['events/2026/05/cartel.jpg'],
            'a gallery photo' => ['galleries/2026/05/foto.jpg'],
            'a folder that only starts like it' => ['inventory-old/foto.jpg'],
            'a way out of the folder' => ['inventory/../events/2026/05/cartel.jpg'],
            'a way out written with backslashes' => ['inventory/..\\events\\cartel.jpg'],
            'an absolute path' => ['/inventory/items/2026/06/a.jpg'],
            'a URL' => ['https://res.example.test/inventory/items/2026/06/a.jpg'],
            'the folder itself' => ['inventory/'],
        ];
    }

    #[DataProvider('pathsOutsideTheModule')]
    public function test_nothing_outside_the_module_folder_is_ever_deleted(string $path): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldNotReceive('delete');
        Storage::set('images', $disk);

        $this->photos()->deleteWhenUnused($path);
    }

    public function test_nothing_is_deleted_while_impersonating(): void
    {
        Storage::disk('images')->put(self::PHOTO, 'jpeg');
        $this->app->instance(ImpersonationContextInterface::class, $this->impersonating());

        $this->photos()->deleteWhenUnused(self::PHOTO);

        Storage::disk('images')->assertExists(self::PHOTO);
    }

    public function test_a_disk_that_fails_is_logged_with_the_path_and_never_reaches_the_caller(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')->with(self::PHOTO)->andThrow(new RuntimeException('The store is down'));
        Storage::set('images', $disk);
        $log = Log::spy();

        $this->photos()->deleteWhenUnused(self::PHOTO);

        $log->shouldHaveReceived('warning')->once()->withArgs(
            static fn (string $message, array $context): bool => $context === ['path' => self::PHOTO, 'exception' => RuntimeException::class],
        );
    }

    public function test_a_disk_that_refuses_is_logged_too(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')->with(self::PHOTO)->andReturn(false);
        Storage::set('images', $disk);
        $log = Log::spy();

        $this->photos()->deleteWhenUnused(self::PHOTO);

        $log->shouldHaveReceived('warning')->once()->withArgs(
            static fn (string $message, array $context): bool => $context === ['path' => self::PHOTO, 'exception' => null],
        );
    }

    public function test_a_check_that_fails_keeps_the_photo(): void
    {
        Storage::disk('images')->put(self::PHOTO, 'jpeg');
        $items = Mockery::mock(ItemRepositoryInterface::class);
        $items->shouldReceive('anyWithPhoto')->andThrow(new RuntimeException('The database is down'));
        $this->app->instance(ItemRepositoryInterface::class, $items);
        $log = Log::spy();

        $this->photos()->deleteWhenUnused(self::PHOTO);

        Storage::disk('images')->assertExists(self::PHOTO);
        $log->shouldHaveReceived('warning')->once()->withArgs(
            static fn (string $message, array $context): bool => $context === ['path' => self::PHOTO, 'exception' => RuntimeException::class],
        );
    }

    private function photos(): InventoryPhotoFiles
    {
        return $this->app->make(InventoryPhotoFiles::class);
    }

    private function impersonating(): ImpersonationContextInterface
    {
        return new class implements ImpersonationContextInterface
        {
            public function isActive(): bool
            {
                return true;
            }

            public function impersonator(): ?Authenticatable
            {
                return null;
            }

            public function target(): ?Authenticatable
            {
                return null;
            }

            public function mode(): ImpersonationMode
            {
                return ImpersonationMode::ReadOnly;
            }
        };
    }
}

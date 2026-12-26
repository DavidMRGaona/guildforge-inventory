<?php

declare(strict_types=1);

namespace Modules\Inventory;

use App\Application\Knowledge\Contracts\KnowledgeCapabilityInterface;
use App\Application\Legal\Contracts\PrivacyPolicyPiecesInterface;
use App\Application\Media\Contracts\MediaUsageSourceInterface;
use App\Application\Modules\DTOs\PanelScriptDTO;
use App\Application\Modules\DTOs\PermissionDTO;
use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Modules\ModuleServiceProvider;
use Modules\Inventory\Application\Services\BarcodeLookupInterface;
use Modules\Inventory\Application\Services\BookCatalogueInterface;
use Modules\Inventory\Application\Services\CategoryServiceInterface;
use Modules\Inventory\Application\Services\ClosingServiceInterface;
use Modules\Inventory\Application\Services\ItemImportServiceInterface;
use Modules\Inventory\Application\Services\ItemPhotoFilesInterface;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Application\Services\LocationServiceInterface;
use Modules\Inventory\Domain\Repositories\CategoryRepositoryInterface;
use Modules\Inventory\Domain\Repositories\ClosingRepositoryInterface;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Filament\Media\InventoryItemPhotoMediaSource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Infrastructure\Knowledge\SeesClosingsCapability;
use Modules\Inventory\Infrastructure\Legal\InventoryPolicyPieces;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentCategoryRepository;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentClosingRepository;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentItemRepository;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentLocationRepository;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentMovementRepository;
use Modules\Inventory\Infrastructure\PersonalData\ActionsPersonalDataSource;
use Modules\Inventory\Infrastructure\Services\Barcode\BarcodeLookup;
use Modules\Inventory\Infrastructure\Services\Barcode\OpenLibraryBookCatalogue;
use Modules\Inventory\Infrastructure\Services\CategoryService;
use Modules\Inventory\Infrastructure\Services\ClosingService;
use Modules\Inventory\Infrastructure\Services\Import\ItemImportService;
use Modules\Inventory\Infrastructure\Services\Import\ItemImportSpreadsheet;
use Modules\Inventory\Infrastructure\Services\InventoryPhotoFiles;
use Modules\Inventory\Infrastructure\Services\ItemService;
use Modules\Inventory\Infrastructure\Services\LocationService;
use Modules\Inventory\Policies\InventoryCategoryPolicy;
use Modules\Inventory\Policies\InventoryClosingPolicy;
use Modules\Inventory\Policies\InventoryItemPolicy;
use Modules\Inventory\Policies\InventoryLocationPolicy;

/**
 * Inventory («Inventario»): the association's assets, as the law asks every association to keep
 * them (LO 1/2002, art. 14.1). A panel tool for the board; resources are discovered from
 * src/Filament/Resources.
 */
final class InventoryServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'inventory';
    }

    public function register(): void
    {
        parent::register();

        $this->app->bind(CategoryRepositoryInterface::class, EloquentCategoryRepository::class);
        $this->app->bind(LocationRepositoryInterface::class, EloquentLocationRepository::class);
        $this->app->bind(CategoryServiceInterface::class, CategoryService::class);
        $this->app->bind(LocationServiceInterface::class, LocationService::class);
        $this->app->bind(ItemRepositoryInterface::class, EloquentItemRepository::class);
        $this->app->bind(MovementRepositoryInterface::class, EloquentMovementRepository::class);
        $this->app->bind(ItemServiceInterface::class, ItemService::class);
        $this->app->bind(ItemPhotoFilesInterface::class, InventoryPhotoFiles::class);
        $this->app->bind(ItemImportServiceInterface::class, ItemImportService::class);
        $this->app->bind(BookCatalogueInterface::class, OpenLibraryBookCatalogue::class);
        $this->app->bind(BarcodeLookupInterface::class, BarcodeLookup::class);
        // Per request: the dialog reads the same upload several times in one request
        $this->app->scoped(ItemImportSpreadsheet::class);
        $this->app->bind(ClosingRepositoryInterface::class, EloquentClosingRepository::class);
        $this->app->bind(ClosingServiceInterface::class, ClosingService::class);
    }

    /**
     * @return array<class-string, class-string>
     */
    public function registerPolicies(): array
    {
        return [
            InventoryCategoryModel::class => InventoryCategoryPolicy::class,
            InventoryLocationModel::class => InventoryLocationPolicy::class,
            InventoryItemModel::class => InventoryItemPolicy::class,
            InventoryClosingModel::class => InventoryClosingPolicy::class,
        ];
    }

    /**
     * What the module keeps about an account: what it did in the inventory (core#1055)
     *
     * @return list<class-string<PersonalDataSourceInterface>>
     */
    public function registerPersonalDataSources(): array
    {
        return [ActionsPersonalDataSource::class];
    }

    /**
     * What the privacy policy says about the module (core >= 3.128, core#1278).
     *
     * @return array<class-string<PrivacyPolicyPiecesInterface>>
     */
    public function registerPrivacyPolicyPieces(): array
    {
        return [InventoryPolicyPieces::class];
    }

    /**
     * «Fotos del inventario»: the photos of the items, under inventory/
     *
     * @return array<class-string<MediaUsageSourceInterface>>
     */
    public function registerMediaSources(): array
    {
        return [InventoryItemPhotoMediaSource::class];
    }

    /**
     * The barcode scanner, built with the module and loaded by the core on the create and edit
     * pages of an item only, the two that open the camera (AllowCameraOnThisPage)
     *
     * @return list<PanelScriptDTO>
     */
    public function registerPanelScripts(): array
    {
        return [
            new PanelScriptDTO('resources/js/panel/barcodeScanner.ts', [CreateInventoryItem::class, EditInventoryItem::class]),
        ];
    }

    /**
     * @return array<class-string<KnowledgeCapabilityInterface>>
     */
    public function registerKnowledgeCapabilities(): array
    {
        return [SeesClosingsCapability::class];
    }

    /**
     * None is suggested for any role: an administrator gives them to the roles of the board
     *
     * @return array<PermissionDTO>
     */
    public function registerPermissions(): array
    {
        $permissions = [];

        foreach (['view_any', 'manage', 'close'] as $action) {
            $permissions[] = new PermissionDTO(
                name: 'inventory.'.$action,
                label: __('inventory::messages.permissions.'.$action),
                group: __('inventory::messages.title'),
                description: __('inventory::messages.permissions.'.$action.'_description'),
                module: $this->moduleName(),
            );
        }

        return $permissions;
    }
}

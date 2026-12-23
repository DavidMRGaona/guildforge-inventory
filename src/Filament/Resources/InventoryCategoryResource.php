<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Inventory\Application\Services\CategoryServiceInterface;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\CreateInventoryCategory;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\EditInventoryCategory;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\ListInventoryCategories;
use Modules\Inventory\Filament\Support\CatalogueFields;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;

/**
 * «Catálogos → Categorías de inventario»: listed with `inventory.view_any`, written with
 * `inventory.manage` (InventoryCategoryPolicy). Every write goes through CategoryServiceInterface.
 */
final class InventoryCategoryResource extends BaseResource
{
    protected static ?string $model = InventoryCategoryModel::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'categorias-de-inventario';

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Catalogues->getLabel();
    }

    public static function getNavigationLabel(): string
    {
        return self::text('navigation');
    }

    public static function getModelLabel(): string
    {
        return self::text('model.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return self::text('model.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->description(__('inventory::messages.no_people'))
                ->schema([
                    CatalogueFields::name(static fn (string $name, ?string $exceptId): bool => app(CategoryServiceInterface::class)->isNameTaken($name, $exceptId)),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('inventory::messages.catalogues.fields.name'))
                    ->searchable()
                    ->wrap(),

                CatalogueFields::updatedAt(),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    EditAction::make(),
                    self::deleteAction(DeleteAction::make()),
                ]),
            ])
            // Only the whole list: dragging a searched one would number just the rows shown
            ->reorderable('sort', static fn (ListInventoryCategories $livewire): bool => ! $livewire->hasTableSearch())
            ->defaultSort('sort');
    }

    public static function deleteAction(DeleteAction $action): DeleteAction
    {
        return CatalogueFields::deleteAction(
            $action,
            self::text('delete_description'),
            static function (string $id): void {
                app(CategoryServiceInterface::class)->delete($id);
            },
            static fn (string $id): bool => app(CategoryServiceInterface::class)->isInUse($id),
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryCategories::route('/'),
            'create' => CreateInventoryCategory::route('/create'),
            'edit' => EditInventoryCategory::route('/{record}/edit'),
        ];
    }

    private static function text(string $key): string
    {
        return (string) __('inventory::messages.categories.'.$key);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Inventory\Application\Services\LocationServiceInterface;
use Modules\Inventory\Domain\Entities\Location;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\CreateInventoryLocation;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\EditInventoryLocation;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\ListInventoryLocations;
use Modules\Inventory\Filament\Support\CatalogueFields;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;

/**
 * «Catálogos → Ubicaciones de inventario»: listed with `inventory.view_any`, written with
 * `inventory.manage` (InventoryLocationPolicy). Every write goes through LocationServiceInterface.
 */
final class InventoryLocationResource extends BaseResource
{
    protected static ?string $model = InventoryLocationModel::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static ?int $navigationSort = 55;

    protected static ?string $slug = 'ubicaciones-de-inventario';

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
                // Once for both fields: either could say who keeps the goods
                ->description(__('inventory::messages.no_people'))
                ->schema([
                    CatalogueFields::name(static fn (string $name, ?string $exceptId): bool => app(LocationServiceInterface::class)->isNameTaken($name, $exceptId)),

                    Textarea::make('description')
                        ->label(self::text('fields.description'))
                        ->helperText(self::text('helpers.description'))
                        ->maxLength(Location::DESCRIPTION_MAX_LENGTH)
                        ->rows(3),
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

                TextColumn::make('description')
                    ->label(self::text('fields.description'))
                    ->limit(80)
                    ->wrap()
                    ->visibleFrom('sm'),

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
            ->reorderable('sort', static fn (ListInventoryLocations $livewire): bool => ! $livewire->hasTableSearch())
            ->defaultSort('sort');
    }

    public static function deleteAction(DeleteAction $action): DeleteAction
    {
        return CatalogueFields::deleteAction(
            $action,
            self::text('delete_description'),
            static function (string $id): void {
                app(LocationServiceInterface::class)->delete($id);
            },
            static fn (string $id): bool => app(LocationServiceInterface::class)->isInUse($id),
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryLocations::route('/'),
            'create' => CreateInventoryLocation::route('/create'),
            'edit' => EditInventoryLocation::route('/{record}/edit'),
        ];
    }

    private static function text(string $key): string
    {
        return (string) __('inventory::messages.locations.'.$key);
    }
}

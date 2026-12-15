<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ListInventoryClosings;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\PrintInventoryClosing;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ViewInventoryClosing;
use Modules\Inventory\Filament\Support\ClosingActions;
use Modules\Inventory\Filament\Support\ClosingTexts;
use Modules\Inventory\Filament\Support\ExportActions;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

/**
 * «Asociación → Inventario → Cierres del inventario»: the inventory closed on a day, as the
 * general assembly approves it. Seen with `inventory.view_any`; closed, reopened and approved
 * with `inventory.close` (InventoryClosingPolicy, ClosingActions), always through
 * ClosingServiceInterface. There is no form: a closing is only read, and an approved one is final.
 * Printed and exported with `inventory.view_any` only (ExportActions, PrintInventoryClosing).
 */
final class InventoryClosingResource extends BaseResource
{
    protected static ?string $model = InventoryClosingModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-lock-closed';

    protected static ?int $navigationSort = 25;

    protected static ?string $slug = 'cierres-del-inventario';

    protected static ?string $recordTitleAttribute = 'label';

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Association->getLabel();
    }

    /**
     * Under «Inventario» for whoever sees the items; on its own for whoever may only close, since
     * Filament hides an entry whose parent is not shown
     */
    public static function getNavigationParentItem(): ?string
    {
        return InventoryItemResource::canViewAny() ? InventoryItemResource::getNavigationLabel() : null;
    }

    public static function getNavigationLabel(): string
    {
        return ClosingTexts::text('navigation');
    }

    public static function getModelLabel(): string
    {
        return ClosingTexts::text('model.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return ClosingTexts::text('model.plural');
    }

    public static function infolist(Schema $schema): Schema
    {
        /** @var view-string $items */
        $items = 'inventory::filament.closing-items';

        return $schema->components([
            Section::make(ClosingTexts::text('sections.closing'))
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextEntry::make('label')
                        ->label(self::field('label')),
                    TextEntry::make('closed_on')
                        ->label(self::field('closed_on'))
                        ->date('d/m/Y'),
                    TextEntry::make('status')
                        ->label(self::field('status'))
                        ->badge()
                        ->formatStateUsing(static fn (mixed $state): string => ClosingTexts::status($state))
                        ->color(static fn (mixed $state): string => ClosingTexts::statusColor($state)),
                    TextEntry::make('closed_by')
                        ->label(self::field('closed_by'))
                        ->state(static fn (InventoryClosingModel $record): string => ClosingTexts::person($record->closer)),
                ]),

            Section::make(ClosingTexts::text('sections.approval'))
                ->columns(['default' => 1, 'md' => 3])
                ->visible(static fn (InventoryClosingModel $record): bool => $record->isApproved())
                ->schema([
                    TextEntry::make('approved_on')
                        ->label(self::field('approved_on'))
                        ->date('d/m/Y'),
                    TextEntry::make('approval_reference')
                        ->label(self::field('approval_reference')),
                    TextEntry::make('approved_by')
                        ->label(self::field('approved_by'))
                        ->state(static fn (InventoryClosingModel $record): string => ClosingTexts::person($record->approver)),
                ]),

            Section::make(ClosingTexts::text('sections.totals'))
                ->description(ClosingTexts::text('sections.totals_description'))
                ->columns(['default' => 2, 'md' => 4])
                ->schema([
                    TextEntry::make('items_count')
                        ->label(self::field('items_count'))
                        ->numeric(),
                    TextEntry::make('units_count')
                        ->label(self::field('units_count'))
                        ->numeric(),
                    TextEntry::make('total_value_cents')
                        ->label(self::field('total_value'))
                        ->formatStateUsing(static fn (mixed $state): string => ClosingTexts::cents($state)),
                    TextEntry::make('unvalued_count')
                        ->label(self::field('unvalued_count'))
                        ->numeric(),
                ]),

            Section::make(ClosingTexts::text('sections.items'))
                ->schema([
                    View::make($items)
                        ->viewData(static fn (InventoryClosingModel $record): array => [
                            'groups' => ClosingTexts::groups($record),
                            'total' => ClosingTexts::totals($record->items_count, $record->units_count, Money::fromCents($record->total_value_cents), $record->unvalued_count),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')
                    ->label(self::field('label'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('closed_on')
                    ->label(self::field('closed_on'))
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('status')
                    ->label(self::field('status'))
                    ->badge()
                    ->formatStateUsing(static fn (mixed $state): string => ClosingTexts::status($state))
                    ->color(static fn (mixed $state): string => ClosingTexts::statusColor($state)),

                TextColumn::make('items_count')
                    ->label(self::field('items_count'))
                    ->numeric()
                    ->alignCenter()
                    ->visibleFrom('sm'),

                TextColumn::make('total_value_cents')
                    ->label(self::field('total_value'))
                    ->formatStateUsing(static fn (mixed $state): string => ClosingTexts::cents($state))
                    ->visibleFrom('md'),

                TextColumn::make('unvalued_count')
                    ->label(self::field('unvalued_count'))
                    ->numeric()
                    ->alignCenter()
                    ->visibleFrom('xl'),

                TextColumn::make('approved_on')
                    ->label(self::field('approved_on'))
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->visibleFrom('xl'),

                TextColumn::make('approval_reference')
                    ->label(self::field('approval_reference'))
                    ->limit(50)
                    ->wrap()
                    ->placeholder('—')
                    ->visibleFrom('2xl'),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    ViewAction::make(),
                    ExportActions::print(),
                    ...ExportActions::closing(),
                    ClosingActions::reopen(),
                    ClosingActions::approve(),
                ]),
            ])
            ->defaultSort('closed_on', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryClosings::route('/'),
            'view' => ViewInventoryClosing::route('/{record}'),
            'print' => PrintInventoryClosing::route('/{record}/imprimir'),
        ];
    }

    private static function field(string $key): string
    {
        return ClosingTexts::text('fields.'.$key);
    }
}

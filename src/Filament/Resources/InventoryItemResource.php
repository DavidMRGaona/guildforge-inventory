<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources;

use App\Application\Services\TimezoneServiceInterface;
use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Modules\Inventory\Application\Services\AcquisitionDateRule;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\Exceptions\ItemInClosingException;
use Modules\Inventory\Domain\Exceptions\ItemNotFoundException;
use Modules\Inventory\Domain\ValueObjects\Barcode;
use Modules\Inventory\Domain\ValueObjects\CentsSum;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Filament\Media\InventoryItemPhotoMediaSource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Filament\Support\BarcodeScannerAsset;
use Modules\Inventory\Filament\Support\ConfirmedDeletion;
use Modules\Inventory\Filament\Support\ItemFormData;
use Modules\Inventory\Filament\Support\ItemMovementActions;
use Modules\Inventory\Filament\Support\ItemTexts;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Queries\InventoryTotalsQuery;

/**
 * «Asociación → Inventario»: the association's assets, seen with `inventory.view_any` and written
 * with `inventory.manage` (InventoryItemPolicy). Every write goes through ItemServiceInterface,
 * which records each change in the item's history. Location and quantities are set when the item
 * is added and only change through «Dar de baja», «Trasladar» and «Ajustar recuento»
 * (ItemMovementActions), never from this form. Movements are only read («Ver historial»): no page
 * edits or deletes them.
 */
final class InventoryItemResource extends BaseResource
{
    /** Units one item may be added with: more is surely a typo */
    public const int MAX_UNITS = InventoryItem::MAX_UNITS;

    /** Photos accepted, by the type detected on the server, with the extension they are stored under */
    private const array PHOTO_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    protected static ?string $model = InventoryItemModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'inventario';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Association->getLabel();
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

    /**
     * The panel search (inventory#29) finds an item by its name or by the barcode read off its box
     *
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'barcode'];
    }

    /**
     * @return Builder<InventoryItemModel>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        /** @var Builder<InventoryItemModel> $query */
        $query = parent::getGlobalSearchEloquentQuery();

        return $query->with(['category', 'location']);
    }

    /**
     * Where an item is filed and kept, which tells apart two items with one name
     *
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof InventoryItemModel) {
            return [];
        }

        return array_filter([
            self::text('fields.category') => $record->category?->name,
            self::text('fields.location') => $record->location?->name,
        ], static fn (?string $value): bool => $value !== null);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(self::text('sections.item'))
                // Once for the name and the description
                ->description(__('inventory::messages.no_people_item'))
                ->columns(2)
                ->schema([
                    self::barcodeInput(),

                    TextInput::make('name')
                        ->label(self::text('fields.name'))
                        ->required()
                        ->maxLength(ItemDetails::NAME_MAX_LENGTH)
                        ->columnSpanFull(),

                    Textarea::make('description')
                        ->label(self::text('fields.description'))
                        ->maxLength(ItemDetails::DESCRIPTION_MAX_LENGTH)
                        ->rows(3)
                        ->columnSpanFull(),

                    Select::make('category_id')
                        ->label(self::text('fields.category'))
                        ->options(static fn (): array => self::categoryOptions())
                        ->required()
                        ->native(false),

                    Select::make('location_id')
                        ->label(self::text('fields.location'))
                        ->helperText(self::text('helpers.location'))
                        ->options(static fn (): array => self::locationOptions())
                        ->required()
                        ->native(false)
                        ->visibleOn('create'),

                    TextInput::make('initial_quantity')
                        ->label(self::text('fields.initial_quantity'))
                        ->helperText(self::text('helpers.initial_quantity'))
                        ->integer()
                        ->required()
                        ->default(1)
                        ->minValue(1)
                        ->maxValue(self::MAX_UNITS)
                        ->visibleOn('create'),

                    // Shown, never sent: only movements change them
                    TextEntry::make('location_shown')
                        ->label(self::text('fields.location'))
                        ->state(static fn (?InventoryItemModel $record): string => (string) $record?->location?->name)
                        ->visibleOn('edit'),

                    TextEntry::make('quantity_shown')
                        ->label(self::text('fields.quantity'))
                        ->state(static fn (?InventoryItemModel $record): string => self::text('quantity_of', [
                            'quantity' => $record->quantity ?? 0,
                            'initial' => $record->initial_quantity ?? 0,
                        ]))
                        ->visibleOn('edit'),

                    Select::make('condition')
                        ->label(self::text('fields.condition'))
                        ->options(ItemTexts::conditions())
                        ->default(ItemCondition::Good->value)
                        ->required()
                        ->native(false),
                ]),

            Section::make(self::text('sections.acquisition'))
                ->description(self::text('sections.acquisition_description'))
                ->columns(2)
                ->schema([
                    Select::make('acquisition_type')
                        ->label(self::text('fields.acquisition_type'))
                        ->options(ItemTexts::acquisitionTypes())
                        ->default(AcquisitionType::Purchase->value)
                        ->required()
                        ->native(false),

                    DatePicker::make('acquired_on')
                        ->label(self::text('fields.acquired_on'))
                        ->helperText(self::text('helpers.acquired_on'))
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->maxDate(static fn (): string => app(TimezoneServiceInterface::class)->today()->format('Y-m-d'))
                        ->rule(static fn (?Model $record): Closure => self::acquisitionDateRule($record)),

                    self::amountInput('unit_value')
                        ->helperText(self::text('helpers.unit_value'))
                        ->rule(static fn (Get $get, ?Model $record): Closure => self::totalValueRule($get, $record)),

                    TextInput::make('voucher_reference')
                        ->label(self::text('fields.voucher_reference'))
                        ->helperText(self::text('helpers.voucher_reference').' '.__('inventory::messages.no_people'))
                        ->maxLength(ItemDetails::VOUCHER_MAX_LENGTH),

                    self::amountInput('book_value')
                        ->helperText(self::text('helpers.book_value')),

                    Textarea::make('encumbrances')
                        ->label(self::text('fields.encumbrances'))
                        ->helperText(self::text('helpers.encumbrances').' '.__('inventory::messages.no_people'))
                        ->maxLength(ItemDetails::ENCUMBRANCES_MAX_LENGTH)
                        ->rows(2),
                ]),

            Section::make(self::text('sections.other'))
                ->schema([
                    // Uploaded or copied by «Código de barras», never chosen from the media library (inventory#24):
                    // the folder is hidden there, and the module deletes the photos it lets go of
                    FileUpload::make('image_public_id')
                        ->label(self::text('fields.image'))
                        ->image()
                        ->acceptedFileTypes(array_keys(self::PHOTO_TYPES))
                        ->disk('images')
                        ->directory(static fn (): string => InventoryItemPhotoMediaSource::ITEMS_FOLDER.app(TimezoneServiceInterface::class)->today()->format('Y/m'))
                        // Named by the type detected on the server, never by the name the browser sent
                        ->getUploadedFileNameForStorageUsing(
                            static fn (TemporaryUploadedFile $file): string => Str::uuid()->toString().'.'.(self::PHOTO_TYPES[$file->getMimeType()] ?? 'jpg')
                        )
                        // A phone photo is shrunk in the browser before it is sent (inventory#22): longest side 2000 px,
                        // never cropped and never enlarged. The type stays the one it had, so a PNG keeps its
                        // transparency. Only a convenience: the server checks type and size again below
                        ->automaticallyResizeImagesMode('contain')
                        ->automaticallyResizeImagesToWidth('2000')
                        ->automaticallyResizeImagesToHeight('2000')
                        ->automaticallyUpscaleImagesWhenResizing(false)
                        // Not maxSize(): FilePond would check that limit on the original file, before shrinking it,
                        // and refuse the very photo this shrinks. The 5 MB limit is checked on the server only
                        ->rule('max:5120')
                        ->nullable()
                        // Besides an upload, only the item's own photo and the one «Código de barras» copied from
                        // another item (the same stored file, shared); Filament refuses any other path
                        ->preventFilePathTampering(
                            true,
                            allowFilePathUsing: static fn (string $file, FileUpload $component): bool => in_array($file, $component->getOriginalFilePaths(), true)
                                || in_array($file, self::copiedPhotos($component->getLivewire()), true),
                        ),

                    Textarea::make('notes')
                        ->label(self::text('fields.notes'))
                        ->helperText(__('inventory::messages.no_people'))
                        ->maxLength(ItemDetails::NOTES_MAX_LENGTH)
                        ->rows(3),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Whether a closing copied each row, read with the page so the deletion asks no more
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['category', 'location'])->withExists('closingCopies'))
            ->description(static fn (HasTable $livewire): string => self::totals($livewire))
            ->columns([
                TextColumn::make('name')
                    ->label(self::text('fields.name'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('category.name')
                    ->label(self::text('fields.category'))
                    ->visibleFrom('md'),

                TextColumn::make('location.name')
                    ->label(self::text('fields.location'))
                    ->visibleFrom('xl'),

                TextColumn::make('quantity')
                    ->label(self::text('fields.units'))
                    ->numeric()
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('total_value')
                    ->label(self::text('fields.total_value'))
                    ->state(static fn (InventoryItemModel $record): string => $record->unit_value === null || ! Money::isDecimal($record->unit_value)
                        ? ItemTexts::storedMoney($record->unit_value)
                        // Never fails, whatever a row written around the module holds
                        : ItemTexts::sum(CentsSum::product(Money::fromDecimal($record->unit_value)->cents, $record->quantity)))
                    ->visibleFrom('sm'),

                TextColumn::make('condition')
                    ->label(self::text('fields.condition'))
                    ->badge()
                    ->formatStateUsing(static fn (mixed $state): string => ItemTexts::condition($state))
                    ->color(static fn (mixed $state): string => match ($state) {
                        ItemCondition::Good->value => 'success',
                        ItemCondition::Worn->value => 'warning',
                        default => 'danger',
                    })
                    ->visibleFrom('xl'),

                TextColumn::make('acquisition_type')
                    ->label(self::text('fields.acquisition_type'))
                    ->formatStateUsing(static fn (mixed $state): string => ItemTexts::acquisitionType($state))
                    ->visibleFrom('2xl'),

                TextColumn::make('acquired_on')
                    ->label(self::text('fields.acquired_on'))
                    ->date('d/m/Y')
                    ->placeholder(self::text('unknown_date'))
                    ->sortable()
                    ->visibleFrom('2xl'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(self::text('filters.status'))
                    ->options([
                        'in_force' => self::text('filters.in_force'),
                        'retired' => self::text('filters.retired'),
                        'all' => self::text('filters.all'),
                    ])
                    ->default('in_force')
                    ->selectablePlaceholder(false)
                    ->query(static fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'retired' => $query->where('quantity', 0),
                        'all' => $query,
                        default => $query->where('quantity', '>', 0),
                    }),

                SelectFilter::make('category_id')
                    ->label(self::text('fields.category'))
                    ->options(static fn (): array => self::categoryOptions()),

                SelectFilter::make('location_id')
                    ->label(self::text('fields.location'))
                    ->options(static fn (): array => self::locationOptions()),

                SelectFilter::make('condition')
                    ->label(self::text('fields.condition'))
                    ->options(ItemTexts::conditions()),

                SelectFilter::make('acquisition_type')
                    ->label(self::text('fields.acquisition_type'))
                    ->options(ItemTexts::acquisitionTypes()),

                SelectFilter::make('missing')
                    ->label(self::text('filters.missing'))
                    ->options([
                        'value' => self::text('filters.unvalued'),
                        'date' => self::text('filters.undated'),
                    ])
                    ->query(static fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'value' => $query->whereNull('unit_value'),
                        'date' => $query->whereNull('acquired_on'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    EditAction::make(),
                    ItemMovementActions::retire(),
                    ItemMovementActions::relocate(),
                    ItemMovementActions::adjustCount(),
                    ItemMovementActions::history(),
                    self::deleteAction(DeleteAction::make()),
                ]),
            ])
            ->defaultSort('name');
    }

    /**
     * Only for an item made by mistake: hidden once any closing copied it, and the service checks
     * again, so one closed while the dialog was open only gets the refusal notice
     */
    public static function deleteAction(DeleteAction $action): DeleteAction
    {
        return ConfirmedDeletion::configure(
            $action,
            self::text('delete_description'),
            static function (string $id): bool {
                try {
                    app(ItemServiceInterface::class)->delete($id);
                } catch (ItemNotFoundException) {
                    // Deleted meanwhile: what was asked is done
                } catch (ItemInClosingException) {
                    return false;
                }

                return true;
            },
        )
            ->hidden(static function (Model $record): bool {
                // Read with the list's rows; the edit page asks the service
                $preloaded = $record->getAttribute('closing_copies_exists');

                return $preloaded !== null
                    ? (bool) $preloaded
                    : app(ItemServiceInterface::class)->isInAnyClosing((string) $record->getKey());
            })
            ->failureNotificationTitle(self::text('delete_in_closing'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryItems::route('/'),
            'create' => CreateInventoryItem::route('/create'),
            'edit' => EditInventoryItem::route('/{record}/edit'),
        ];
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function text(string $key, array $replace = []): string
    {
        return (string) __('inventory::messages.items.'.$key, $replace);
    }

    /**
     * «Código de barras»: typed (a USB or Bluetooth reader types it too, ending with Enter, which
     * only leaves the field instead of saving) or read with the camera through «Escanear». Either
     * way the page looks it up on the server (LooksUpBarcodes). The scanner is a script of the
     * module, which the core loads on these two pages only (registerPanelScripts); without it, or without a
     * camera, the field still takes the code typed.
     */
    private static function barcodeInput(): TextInput
    {
        return TextInput::make('barcode')
            ->label(self::text('fields.barcode'))
            ->helperText(self::text('helpers.barcode'))
            ->maxLength(Barcode::MAX_TYPED_LENGTH)
            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && trim($value) !== '' && ! Barcode::tryFrom($value) instanceof Barcode) {
                    $fail(self::text('validation.barcode'));
                }
            })
            ->live(onBlur: true)
            ->afterStateUpdated(static function (mixed $state, mixed $livewire): void {
                if ($livewire instanceof CreateInventoryItem || $livewire instanceof EditInventoryItem) {
                    $livewire->barcodeTyped($state);
                }
            })
            ->extraInputAttributes([
                'autocomplete' => 'off',
                'enterkeyhint' => 'search',
                // The scanner's dialog texts; its script is the core's to load (registerPanelScripts)
                BarcodeScannerAsset::TEXTS_ATTRIBUTE => BarcodeScannerAsset::texts(),
                'x-on:keydown.enter.prevent' => '$event.target.blur()',
            ])
            ->suffixAction(
                Action::make('scanBarcode')
                    ->label(self::text('barcode.scan'))
                    ->tooltip(self::text('barcode.scan'))
                    ->icon('heroicon-o-camera')
                    // In the browser: the scanner answers with the code, then the page looks it up
                    ->alpineClickHandler(BarcodeScannerAsset::clickHandler())
            )
            ->columnSpanFull();
    }

    /**
     * The photo the page copied from another item with the same barcode, which the field accepts
     * as it accepts the record's own: set by the server only (LooksUpBarcodes)
     *
     * @return list<string>
     */
    private static function copiedPhotos(mixed $livewire): array
    {
        $copied = $livewire instanceof CreateInventoryItem || $livewire instanceof EditInventoryItem
            ? $livewire->copiedBarcodePhoto
            : null;

        return is_string($copied) && $copied !== '' ? [$copied] : [];
    }

    /**
     * The totals of what the list shows now, with its filters and search
     */
    private static function totals(HasTable $livewire): string
    {
        $query = $livewire->getFilteredTableQuery();

        if (! $query instanceof Builder) {
            return '';
        }

        /** @var Builder<InventoryItemModel> $query */
        return ItemTexts::totals(app(InventoryTotalsQuery::class)->of($query));
    }

    /**
     * The acquisition date as AcquisitionDateRule allows it: for a new item, after the last
     * closing too, approved or not; for one that exists, only never after today. The date the item
     * already has is never checked again
     */
    private static function acquisitionDateRule(?Model $record): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $typed = is_string($value) ? substr($value, 0, 10) : '';
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $typed);

            if (! $date instanceof DateTimeImmutable) {
                return;
            }

            $current = $record?->getAttribute('acquired_on');

            if ($current instanceof DateTimeInterface && $current->format('Y-m-d') === $typed) {
                return;
            }

            $rule = app(AcquisitionDateRule::class);
            $refusal = $record instanceof Model ? $rule->correctionRefusal($date) : $rule->refusal($date);

            if ($refusal !== null) {
                $fail(ItemTexts::dateRefusal('validation.acquired_on', $refusal));
            }
        };
    }

    /**
     * The units times the unit value are never worth more than an amount holds: the units being
     * acquired when creating, those in force when editing. The service checks it again under the
     * item's lock, so units adjusted meanwhile count.
     */
    private static function totalValueRule(Get $get, ?Model $record): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
            $amount = ItemFormData::amount($value);
            $units = $record instanceof InventoryItemModel ? $record->quantity : self::units($get('initial_quantity'));

            if ($amount === null || $units === null || ! Money::isDecimal($amount)) {
                // Malformed amounts and units are their own fields' to refuse
                return;
            }

            if (! Money::fromDecimal($amount)->fitsTimes($units)) {
                $fail(ItemTexts::unitValueTooHigh($units));
            }
        };
    }

    /**
     * The units typed, when they are a whole number the field accepts
     */
    private static function units(mixed $value): ?int
    {
        $units = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($units) && $units >= 1 && $units <= self::MAX_UNITS ? $units : null;
    }

    /**
     * Euros with two decimals at most, never negative; empty means unknown. Checked as Money reads
     * it, so a value the browser takes as a number but is no amount («.5», «+5», «-0») is refused
     * on the field
     */
    private static function amountInput(string $name): TextInput
    {
        return TextInput::make($name)
            ->label(self::text('fields.'.$name))
            ->numeric()
            ->step('0.01')
            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                $amount = ItemFormData::amount($value);

                if ($amount !== null && ! Money::isDecimal($amount)) {
                    $fail(self::text('validation.amount'));
                }
            })
            ->suffix('€');
    }

    /**
     * @return array<string, string>
     */
    private static function categoryOptions(): array
    {
        /** @var array<string, string> */
        return InventoryCategoryModel::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<string, string>
     */
    private static function locationOptions(): array
    {
        /** @var array<string, string> */
        return InventoryLocationModel::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all();
    }
}

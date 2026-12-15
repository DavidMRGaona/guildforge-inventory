<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use App\Application\Spreadsheets\DTOs\SpreadsheetTemplateDTO;
use App\Application\Spreadsheets\Services\SpreadsheetWriterInterface;
use App\Domain\Spreadsheets\Exceptions\SpreadsheetReadException;
use App\Domain\Spreadsheets\SpreadsheetReadFailure;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\QueryException;
use Modules\Inventory\Application\DTOs\Import\ItemImportPreviewDTO;
use Modules\Inventory\Application\DTOs\Import\ItemImportProblemDTO;
use Modules\Inventory\Application\DTOs\Import\ItemImportResultDTO;
use Modules\Inventory\Application\Services\ItemImportServiceInterface;
use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Enums\ImportColumn;
use Modules\Inventory\Domain\Enums\ImportProblem;
use Modules\Inventory\Domain\Exceptions\ItemImportFailedException;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentMovementRepository;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\WritesImportFiles;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Importing an inventory kept in a spreadsheet: every row checked and previewed, then all of it
 * or nothing written in one transaction, each item with an `imported` movement dated the day of
 * the import. Problems name the row and the column, never what the cell holds.
 */
final class ItemImportServiceTest extends ModuleTestCase
{
    use CreatesInventoryClosings;
    use CreatesInventoryItems;
    use WritesImportFiles;

    private const string MARKER = 'QX-cell-marker';

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
    }

    public function test_a_valid_file_previews_its_totals_and_what_it_will_create(): void
    {
        $this->aCategory('Mobiliario');
        $this->aLocation('Local');

        $preview = $this->preview([
            $this->importRow(['Cantidad' => '10', 'Valor por unidad' => '12,50']),
            $this->importRow(['Nombre' => 'Mesa', 'Cantidad' => '2', 'Valor por unidad' => '100', 'Categoría' => 'Juegos de mesa']),
            $this->importRow(['Nombre' => 'Dados', 'Cantidad' => '30', 'Ubicación' => 'Armario']),
        ]);

        $this->assertTrue($preview->canImport());
        $this->assertSame([], $preview->problems);
        $this->assertSame(3, $preview->totals->items);
        $this->assertSame(42, $preview->totals->units);
        $this->assertSame(32500, $preview->totals->value?->cents);
        $this->assertSame(1, $preview->totals->unvalued);
        $this->assertSame(['Juegos de mesa'], $preview->newCategories);
        $this->assertSame(['Armario'], $preview->newLocations);
    }

    public function test_new_categories_and_locations_are_compared_without_capitals_or_surrounding_spaces(): void
    {
        $this->aCategory('Mobiliario');
        $this->aLocation('Local');

        $preview = $this->preview([
            $this->importRow(['Categoría' => '  MOBILIARIO ', 'Ubicación' => 'local']),
            $this->importRow(['Categoría' => 'Juegos de mesa', 'Ubicación' => 'Armario']),
            $this->importRow(['Categoría' => 'juegos DE mesa ', 'Ubicación' => ' ARMARIO']),
        ]);

        $this->assertSame(['Juegos de mesa'], $preview->newCategories);
        $this->assertSame(['Armario'], $preview->newLocations);

        $this->importAll([
            $this->importRow(['Categoría' => '  MOBILIARIO ', 'Ubicación' => 'local']),
            $this->importRow(['Categoría' => 'Juegos de mesa', 'Ubicación' => 'Armario']),
            $this->importRow(['Categoría' => 'juegos DE mesa ', 'Ubicación' => ' ARMARIO']),
        ]);

        $this->assertSame(['Juegos de mesa', 'Mobiliario'], InventoryCategoryModel::query()->orderBy('name')->pluck('name')->all());
        $this->assertSame(['Armario', 'Local'], InventoryLocationModel::query()->orderBy('name')->pluck('name')->all());
        $mobiliario = InventoryCategoryModel::query()->where('name', 'Mobiliario')->value('id');
        $this->assertSame(1, InventoryItemModel::query()->where('category_id', $mobiliario)->count());
    }

    public function test_importing_creates_each_item_with_an_imported_movement_dated_today(): void
    {
        $actor = UserModel::factory()->create();

        $result = $this->importAll([
            $this->importRow([
                'Nombre' => 'Sillas plegables',
                'Descripción' => 'Grises, de metal',
                'Cantidad' => '10',
                'Estado' => 'Deteriorado',
                'Forma de adquisición' => 'Donación',
                'Fecha de adquisición' => '2019-03-05',
                'Valor por unidad' => '12.5',
                'Justificante' => 'Acta 3/2019',
                'Valor contable' => '100,00',
                'Cargas' => 'Ninguna',
                'Notas' => 'Las dio otra asociación',
            ]),
        ], $actor->id);

        $this->assertTrue($result->imported);
        $item = InventoryItemModel::query()->sole();
        $this->assertSame('Sillas plegables', $item->name);
        $this->assertSame('Grises, de metal', $item->description);
        $this->assertSame(10, $item->quantity);
        $this->assertSame(10, $item->initial_quantity);
        $this->assertSame('worn', $item->getRawOriginal('condition'));
        $this->assertSame('donation', $item->getRawOriginal('acquisition_type'));
        $this->assertSame('2019-03-05', $item->acquired_on?->format('Y-m-d'));
        $this->assertSame('12.50', $item->unit_value);
        $this->assertSame('Acta 3/2019', $item->voucher_reference);
        $this->assertSame('100.00', $item->book_value);
        $this->assertSame('Ninguna', $item->encumbrances);
        $this->assertSame('Las dio otra asociación', $item->notes);
        $this->assertSame($actor->id, $item->created_by);

        $movement = InventoryMovementModel::query()->sole();
        $this->assertSame($item->id, $movement->item_id);
        $this->assertSame('imported', $movement->getRawOriginal('type'));
        $this->assertSame(10, $movement->quantity_delta);
        // The day of the import, not the acquisition date: the movement records the registration
        $this->assertSame('2026-06-15', $movement->occurred_on->format('Y-m-d'));
        $this->assertSame($actor->id, $movement->actor_id);
    }

    public function test_nothing_is_imported_on_a_day_the_inventory_is_closed_approved_or_not(): void
    {
        // Closed today, not approved yet: the imported movements would be dated on it
        $this->aClosing(['closed_on' => '2026-06-15', 'label' => 'Cierre de hoy']);

        $this->assertSame(DateRefusal::Closed, $this->preview([$this->importRow()])->importDateRefusal);
        $result = $this->importAll([$this->importRow()]);

        $this->assertFalse($result->imported);
        $this->assertSame(DateRefusal::Closed, $result->preview->importDateRefusal);
        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_acquisition_dates_before_a_closing_are_imported_after_it(): void
    {
        $this->aClosing(['closed_on' => '2025-12-31']);

        $result = $this->importAll([$this->importRow(['Fecha de adquisición' => '2019-03-05'])]);

        $this->assertTrue($result->imported);
        $this->assertSame('2019-03-05', InventoryItemModel::query()->sole()->acquired_on?->format('Y-m-d'));
    }

    public function test_items_without_a_value_or_a_date_are_imported_as_unknown(): void
    {
        $this->importAll([$this->importRow()]);

        $item = InventoryItemModel::query()->sole();
        $this->assertNull($item->acquired_on);
        $this->assertNull($item->unit_value);
        $this->assertNull($item->book_value);
        $this->assertNull($item->description);
        $this->assertSame('2026-06-15', InventoryMovementModel::query()->sole()->occurred_on->format('Y-m-d'));
    }

    public function test_acquisition_dates_long_past_are_accepted(): void
    {
        $this->importAll([
            $this->importRow(['Fecha de adquisición' => '1998-05-01']),
            $this->importRow(['Fecha de adquisición' => '15/06/2026']),
        ]);

        $this->assertSame(['1998-05-01', '2026-06-15'], InventoryItemModel::query()->orderBy('acquired_on')->get()
            ->map(static fn (InventoryItemModel $item): ?string => $item->acquired_on?->format('Y-m-d'))->all());
    }

    public function test_a_csv_with_comma_decimals_and_day_first_dates_is_read(): void
    {
        $this->importAll([$this->importRow([
            'Fecha de adquisición' => '5/3/2024',
            'Valor por unidad' => '1234,5',
            'Valor contable' => '0,99',
        ])]);

        $item = InventoryItemModel::query()->sole();
        $this->assertSame('2024-03-05', $item->acquired_on?->format('Y-m-d'));
        $this->assertSame('1234.50', $item->unit_value);
        $this->assertSame('0.99', $item->book_value);
    }

    public function test_choices_are_read_by_their_spanish_label_whatever_the_capitals_and_spaces(): void
    {
        $this->importAll([
            $this->importRow(['Estado' => '  BUENO ', 'Forma de adquisición' => 'fabricación propia']),
            $this->importRow(['Estado' => 'inservible', 'Forma de adquisición' => ' COMPRA']),
        ]);

        $this->assertEqualsCanonicalizing(
            [['good', 'own_production'], ['unusable', 'purchase']],
            InventoryItemModel::query()->get()->map(static fn (InventoryItemModel $item): array => [
                $item->getRawOriginal('condition'), $item->getRawOriginal('acquisition_type'),
            ])->all(),
        );
    }

    public function test_an_xlsx_file_is_imported_too(): void
    {
        $bytes = app(SpreadsheetWriterInterface::class)->write(new SpreadsheetTemplateDTO(
            headers: $this->importHeaders(),
            rows: [['Mesa plegable', null, 'Mobiliario', 'Local', 3, 'Bueno', 'Compra', '2024-01-31', 45.5, null, null, null, null, '9788445071793']],
        ));

        $this->importFromPath($this->importFile($bytes));

        $item = InventoryItemModel::query()->sole();
        $this->assertSame(3, $item->quantity);
        $this->assertSame('2024-01-31', $item->acquired_on?->format('Y-m-d'));
        $this->assertSame('45.50', $item->unit_value);
        $this->assertSame('9788445071793', $item->barcode);
    }

    public function test_a_barcode_is_imported_as_the_form_keeps_it(): void
    {
        $this->importAll([
            $this->importRow(['Nombre' => 'Manual antiguo', 'Código de barras' => '0-306-40615-2']),
            $this->importRow(['Nombre' => 'Juego de mesa', 'Código de barras' => ' 036000291452 ']),
            $this->importRow(['Nombre' => 'Sin código']),
        ]);

        $this->assertSame(
            ['Juego de mesa' => '0036000291452', 'Manual antiguo' => '9780306406157', 'Sin código' => null],
            InventoryItemModel::query()->orderBy('name')->pluck('barcode', 'name')->all(),
        );
    }

    public function test_a_code_a_spreadsheet_kept_as_a_number_gets_its_leading_zero_back(): void
    {
        // A sheet that stores 01234565 or 036000291452 as numbers drops their first 0
        $this->importAll([
            $this->importRow(['Nombre' => 'Dados', 'Código de barras' => '1234565']),
            $this->importRow(['Nombre' => 'Juego', 'Código de barras' => '36000291452']),
        ]);

        $this->assertSame(
            ['Dados' => '01234565', 'Juego' => '0036000291452'],
            InventoryItemModel::query()->orderBy('name')->pluck('barcode', 'name')->all(),
        );
    }

    public function test_the_barcode_column_may_be_left_out(): void
    {
        $headers = array_values(array_diff($this->importHeaders(), ['Código de barras']));
        $row = $this->importRow();
        unset($row['Código de barras']);

        $this->importFromPath($this->importCsv([$row], $headers));

        $this->assertNull(InventoryItemModel::query()->sole()->barcode);
    }

    /**
     * @return iterable<string, array{0: array<string, string>, 1: ImportColumn, 2: ImportProblem, 3?: int}>
     */
    public static function problems(): iterable
    {
        yield 'no name' => [['Nombre' => ''], ImportColumn::Name, ImportProblem::Required];
        yield 'name too long' => [['Nombre' => self::MARKER.str_repeat('a', 150)], ImportColumn::Name, ImportProblem::TooLong, 150];
        yield 'description too long' => [['Descripción' => self::MARKER.str_repeat('a', 2000)], ImportColumn::Description, ImportProblem::TooLong, 2000];
        yield 'no category' => [['Categoría' => ''], ImportColumn::Category, ImportProblem::Required];
        yield 'category too long' => [['Categoría' => self::MARKER.str_repeat('a', 80)], ImportColumn::Category, ImportProblem::TooLong, 80];
        yield 'no location' => [['Ubicación' => ''], ImportColumn::Location, ImportProblem::Required];
        yield 'location too long' => [['Ubicación' => self::MARKER.str_repeat('a', 80)], ImportColumn::Location, ImportProblem::TooLong, 80];
        yield 'no quantity' => [['Cantidad' => ''], ImportColumn::Quantity, ImportProblem::Required];
        yield 'quantity with decimals' => [['Cantidad' => '2,5'.self::MARKER], ImportColumn::Quantity, ImportProblem::NotAWholeNumber];
        yield 'quantity zero' => [['Cantidad' => '0'], ImportColumn::Quantity, ImportProblem::UnitsOutOfRange];
        yield 'quantity too large' => [['Cantidad' => '100001'], ImportColumn::Quantity, ImportProblem::UnitsOutOfRange];
        yield 'no condition' => [['Estado' => ''], ImportColumn::Condition, ImportProblem::Required];
        yield 'unknown condition' => [['Estado' => self::MARKER], ImportColumn::Condition, ImportProblem::UnknownCondition];
        yield 'no acquisition type' => [['Forma de adquisición' => ''], ImportColumn::AcquisitionType, ImportProblem::Required];
        yield 'unknown acquisition type' => [['Forma de adquisición' => self::MARKER], ImportColumn::AcquisitionType, ImportProblem::UnknownAcquisitionType];
        yield 'malformed date' => [['Fecha de adquisición' => '31/02/2020'.self::MARKER], ImportColumn::AcquiredOn, ImportProblem::NotADate];
        yield 'impossible date' => [['Fecha de adquisición' => '31/02/2020'], ImportColumn::AcquiredOn, ImportProblem::NotADate];
        yield 'future date' => [['Fecha de adquisición' => '2026-06-16'], ImportColumn::AcquiredOn, ImportProblem::FutureDate];
        yield 'amount with thousands' => [['Valor por unidad' => '1.234,50'], ImportColumn::UnitValue, ImportProblem::NotAnAmount];
        yield 'amount with three decimals' => [['Valor por unidad' => '12,345'], ImportColumn::UnitValue, ImportProblem::NotAnAmount];
        yield 'negative amount' => [['Valor por unidad' => '-3'], ImportColumn::UnitValue, ImportProblem::NotAnAmount];
        yield 'amount with a symbol' => [['Valor contable' => self::MARKER.' €'], ImportColumn::BookValue, ImportProblem::NotAnAmount];
        yield 'voucher too long' => [['Justificante' => self::MARKER.str_repeat('a', 100)], ImportColumn::VoucherReference, ImportProblem::TooLong, 100];
        yield 'encumbrances too long' => [['Cargas' => self::MARKER.str_repeat('a', 500)], ImportColumn::Encumbrances, ImportProblem::TooLong, 500];
        yield 'not a barcode' => [['Código de barras' => self::MARKER], ImportColumn::Barcode, ImportProblem::NotABarcode];
        yield 'seven digits that are no code with a 0 before them' => [['Código de barras' => '1234566'], ImportColumn::Barcode, ImportProblem::NotABarcode];
        yield 'barcode with a wrong check digit' => [['Código de barras' => '978844507179'.self::MARKER], ImportColumn::Barcode, ImportProblem::NotABarcode];
        yield 'notes too long' => [['Notas' => self::MARKER.str_repeat('a', 2000)], ImportColumn::Notes, ImportProblem::TooLong, 2000];
    }

    /**
     * @param  array<string, string>  $cells
     */
    #[DataProvider('problems')]
    public function test_each_problem_names_its_row_and_column_without_the_cell(array $cells, ImportColumn $column, ImportProblem $problem, ?int $max = null): void
    {
        $preview = $this->preview([$this->importRow(), $this->importRow(), $this->importRow($cells)]);

        $this->assertFalse($preview->canImport());
        $this->assertEquals([new ItemImportProblemDTO(4, $column, $problem, $max)], $preview->problems);
        // Nothing the cell held travels with the preview
        $this->assertStringNotContainsString(self::MARKER, serialize($preview));
        // Only names that can be read are told: a category or location refused never is
        $this->assertSame(['Mobiliario'], $preview->newCategories);
        $this->assertSame(['Local'], $preview->newLocations);
    }

    public function test_a_new_name_is_told_even_on_a_row_with_a_problem_elsewhere(): void
    {
        $preview = $this->preview([$this->importRow(['Cantidad' => '0', 'Categoría' => 'Juegos de mesa', 'Ubicación' => 'Armario'])]);

        $this->assertFalse($preview->canImport());
        $this->assertSame(['Juegos de mesa'], $preview->newCategories);
        $this->assertSame(['Armario'], $preview->newLocations);
    }

    public function test_a_row_worth_more_than_an_amount_holds_is_a_problem_however_many_there_are(): void
    {
        // Each row at the limits: 9.999.999.999,99 € a unit and 100.000 units, far past any integer sum
        $rows = array_fill(0, 100, $this->importRow(['Valor por unidad' => '9999999999,99', 'Cantidad' => '100000']));

        $preview = $this->preview($rows);

        $this->assertFalse($preview->canImport());
        $this->assertCount(100, $preview->problems);
        $this->assertEquals(new ItemImportProblemDTO(2, ImportColumn::UnitValue, ImportProblem::AmountTooHigh), $preview->problems[0]);
        $this->assertSame(0, $preview->totals->items);
    }

    public function test_a_row_worth_exactly_the_most_an_amount_holds_is_taken(): void
    {
        $preview = $this->preview([$this->importRow(['Valor por unidad' => '9999999999,99', 'Cantidad' => '1'])]);

        $this->assertTrue($preview->canImport());
        $this->assertSame(Money::MAX_CENTS, $preview->totals->value?->cents);
    }

    public function test_the_most_units_at_the_largest_value_they_allow_are_taken_and_a_cent_more_is_not(): void
    {
        // 100.000 units: 99.999,99 € a unit is the most they may be worth together
        $preview = $this->preview([
            $this->importRow(['Valor por unidad' => '99999,99', 'Cantidad' => '100000']),
            $this->importRow(['Valor por unidad' => '100000,00', 'Cantidad' => '100000']),
        ]);

        $this->assertEquals([new ItemImportProblemDTO(3, ImportColumn::UnitValue, ImportProblem::AmountTooHigh)], $preview->problems);
        $this->assertSame(1, $preview->totals->items);
        $this->assertSame(9_999_999 * 100_000, $preview->totals->value?->cents);
    }

    public function test_a_file_of_items_each_within_the_rule_is_imported_however_much_they_add_up_to(): void
    {
        // The rule is per item, as in the form: together they may be worth more than one item may
        $rows = array_fill(0, ItemImportServiceInterface::MAX_ROWS, $this->importRow(['Valor por unidad' => '9999999999,99', 'Cantidad' => '1']));

        $preview = $this->preview($rows);

        $this->assertSame([], $preview->problems);
        $this->assertTrue($preview->canImport());
        $this->assertSame(ItemImportServiceInterface::MAX_ROWS * Money::MAX_CENTS, $preview->totals->value?->cents);
        $this->assertTrue($this->importAll(array_slice($rows, 0, 2))->imported);
        $this->assertSame(2, InventoryItemModel::query()->count());
    }

    public function test_every_problem_of_a_row_is_listed(): void
    {
        $preview = $this->preview([$this->importRow(['Nombre' => '', 'Cantidad' => 'muchas', 'Estado' => 'Regular'])]);

        $this->assertSame(
            [[2, ImportColumn::Name], [2, ImportColumn::Quantity], [2, ImportColumn::Condition]],
            array_map(static fn (ItemImportProblemDTO $problem): array => [$problem->row, $problem->column], $preview->problems),
        );
    }

    public function test_row_numbers_are_the_files_also_past_blank_rows(): void
    {
        $path = $this->importFile(implode("\n", [
            implode(';', $this->importHeaders()),
            implode(';', $this->importRow()),
            '',
            implode(';', $this->importRow(['Cantidad' => '0'])),
        ])."\n");

        $preview = app(ItemImportServiceInterface::class)->preview($this->sheet($path));

        $this->assertSame([4], array_map(static fn (ItemImportProblemDTO $problem): int => $problem->row, $preview->problems));
    }

    public function test_a_missing_required_column_stops_the_import(): void
    {
        $headers = array_values(array_diff($this->importHeaders(), ['Ubicación', 'Estado']));

        $preview = $this->preview([$this->importRow()], $headers);

        $this->assertFalse($preview->canImport());
        $this->assertSame([ImportColumn::Location, ImportColumn::Condition], $preview->missingColumns);
        $this->assertSame([], $preview->problems);
    }

    public function test_optional_columns_may_be_left_out_and_unknown_ones_are_named(): void
    {
        $headers = ['nombre', 'CATEGORIA', 'Ubicacion', 'Cantidad', 'Estado', 'Forma de adquisicion', 'Código'];
        $row = [...$this->importRow(), 'nombre' => 'Mesa', 'CATEGORIA' => 'Mobiliario', 'Ubicacion' => 'Local', 'Forma de adquisicion' => 'Compra', 'Código' => 'A-1'];

        $preview = $this->preview([$row], $headers);

        $this->assertTrue($preview->canImport());
        $this->assertSame(['Código'], $preview->unknownColumns);
        $this->assertSame([], $preview->missingColumns);
    }

    public function test_a_file_with_one_wrong_row_imports_nothing(): void
    {
        $result = $this->importAll([
            $this->importRow(['Categoría' => 'Juegos de mesa']),
            $this->importRow(['Cantidad' => '0']),
        ]);

        $this->assertFalse($result->imported);
        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame(0, InventoryCategoryModel::query()->count());
        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_a_write_that_fails_halfway_leaves_nothing_behind(): void
    {
        $this->app->instance(MovementRepositoryInterface::class, new class implements MovementRepositoryInterface
        {
            private int $recorded = 0;

            public function record(Movement $movement): void
            {
                if (++$this->recorded === 2) {
                    throw new QueryException('testing', 'insert into inventory_movements', [], new PDOException('connection lost'));
                }

                new EloquentMovementRepository()->record($movement);
            }
        });

        try {
            $this->importAll([
                $this->importRow(['Categoría' => 'Juegos de mesa', 'Ubicación' => 'Armario']),
                $this->importRow(['Nombre' => 'Mesa']),
            ]);
            $this->fail('The failure was swallowed');
        } catch (ItemImportFailedException) {
        }

        $this->assertSame(0, InventoryItemModel::query()->count());
        $this->assertSame(0, InventoryMovementModel::query()->count());
        $this->assertSame(0, InventoryCategoryModel::query()->count());
        $this->assertSame(0, InventoryLocationModel::query()->count());
    }

    public function test_the_import_checks_the_catalogue_again_and_reuses_what_appeared_meanwhile(): void
    {
        $path = $this->importCsv([$this->importRow(['Categoría' => 'Juegos de mesa'])]);
        $preview = app(ItemImportServiceInterface::class)->preview($this->sheet($path));
        $this->assertSame(['Juegos de mesa'], $preview->newCategories);

        // Somebody adds it while the preview is shown
        $category = $this->aCategory('JUEGOS DE MESA');
        $this->importFromPath($path);

        $this->assertSame(1, InventoryCategoryModel::query()->count());
        $this->assertSame($category->id, InventoryItemModel::query()->sole()->category_id);
    }

    public function test_more_rows_than_the_limit_are_refused(): void
    {
        $rows = array_fill(0, ItemImportServiceInterface::MAX_ROWS + 1, $this->importRow());

        try {
            $this->sheet($this->importCsv($rows));
            $this->fail('The file was read');
        } catch (SpreadsheetReadException $exception) {
            $this->assertSame(SpreadsheetReadFailure::TooManyRows, $exception->reason);
        }
    }

    public function test_the_limit_itself_is_accepted(): void
    {
        $rows = array_fill(0, ItemImportServiceInterface::MAX_ROWS, $this->importRow());

        $preview = app(ItemImportServiceInterface::class)->preview($this->sheet($this->importCsv($rows)));

        $this->assertSame(ItemImportServiceInterface::MAX_ROWS, $preview->totals->items);
    }

    public function test_a_file_that_is_not_a_spreadsheet_is_refused(): void
    {
        try {
            $this->sheet($this->importFile("%PDF-1.4\n\x00\x01\x02 binary"));
            $this->fail('The file was read');
        } catch (SpreadsheetReadException $exception) {
            $this->assertSame(SpreadsheetReadFailure::UnsupportedType, $exception->reason);
        }
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  list<string>|null  $headers
     */
    private function preview(array $rows, ?array $headers = null): ItemImportPreviewDTO
    {
        return app(ItemImportServiceInterface::class)->preview($this->sheet($this->importCsv($rows, $headers)));
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    private function importAll(array $rows, ?string $actorId = null): ItemImportResultDTO
    {
        return $this->importFromPath($this->importCsv($rows), $actorId);
    }

    private function importFromPath(string $path, ?string $actorId = null): ItemImportResultDTO
    {
        return app(ItemImportServiceInterface::class)->import($this->sheet($path), $actorId);
    }
}

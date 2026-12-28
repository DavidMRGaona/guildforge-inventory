<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration\Export;

use DateTimeImmutable;
use DateTimeInterface;
use DOMDocument;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Export\CsvInventoryExport;
use Modules\Inventory\Infrastructure\Export\ExportTable;
use Modules\Inventory\Infrastructure\Export\InventoryExportTables;
use Modules\Inventory\Infrastructure\Export\XlsxInventoryExport;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;
use ZipArchive;

/**
 * The inventory and each closing as a spreadsheet: amounts as numbers with two decimals, dates
 * as dates, unvalued items blank (never 0) and no text a spreadsheet could run as a formula. A
 * closing is exported from its copy, never from the items as they are now.
 */
final class InventoryExportTest extends ModuleTestCase
{
    use CreatesInventoryClosings;
    use CreatesInventoryItems;

    private const int NAME = 0;

    private const int DESCRIPTION = 1;

    private const int CATEGORY = 2;

    private const int LOCATION = 3;

    private const int UNITS = 4;

    private const int CONDITION = 5;

    private const int ACQUISITION_TYPE = 6;

    private const int ACQUIRED_ON = 7;

    private const int UNIT_VALUE = 8;

    private const int TOTAL_VALUE = 9;

    private const int VOUCHER = 10;

    private const int BOOK_VALUE = 11;

    private const int ENCUMBRANCES = 12;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    public function test_the_columns_are_the_fields_of_an_item_in_spanish(): void
    {
        $this->assertSame([
            'Nombre',
            'Descripción',
            'Categoría',
            'Ubicación',
            'Unidades',
            'Estado',
            'Forma de adquisición',
            'Fecha de adquisición',
            'Valor por unidad (€)',
            'Valor total (€)',
            'Justificante',
            'Valor contable (€)',
            'Cargas',
        ], $this->currentTable()->headers);
    }

    public function test_the_current_inventory_has_one_row_per_item_with_its_values(): void
    {
        $this->anItem([
            'name' => 'Mesa de juego',
            'description' => 'Plegable',
            'category_id' => $this->aCategory('Mobiliario')->id,
            'location_id' => $this->aLocation('Local')->id,
            'quantity' => 3,
            'condition' => 'worn',
            'acquisition_type' => 'donation',
            'acquired_on' => '2025-03-01',
            'unit_value' => '1234.55',
            'voucher_reference' => 'Acta 7',
            'book_value' => '100.00',
            'encumbrances' => 'Ninguna',
        ]);

        $rows = $this->rows($this->currentTable());

        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame('Mesa de juego', $row[self::NAME]);
        $this->assertSame('Plegable', $row[self::DESCRIPTION]);
        $this->assertSame('Mobiliario', $row[self::CATEGORY]);
        $this->assertSame('Local', $row[self::LOCATION]);
        $this->assertSame(3, $row[self::UNITS]);
        $this->assertSame('Deteriorado', $row[self::CONDITION]);
        $this->assertSame('Donación', $row[self::ACQUISITION_TYPE]);
        $this->assertInstanceOf(DateTimeInterface::class, $row[self::ACQUIRED_ON]);
        $this->assertSame('2025-03-01', $row[self::ACQUIRED_ON]->format('Y-m-d'));
        $this->assertSame(123_455, $this->cents($row[self::UNIT_VALUE]));
        $this->assertSame(370_365, $this->cents($row[self::TOTAL_VALUE]));
        $this->assertSame('Acta 7', $row[self::VOUCHER]);
        $this->assertSame(10_000, $this->cents($row[self::BOOK_VALUE]));
        $this->assertSame('Ninguna', $row[self::ENCUMBRANCES]);
    }

    public function test_an_unvalued_item_is_blank_never_zero(): void
    {
        $this->anItem(['unit_value' => null, 'acquired_on' => null]);

        $row = $this->rows($this->currentTable())[0];

        $this->assertNull($row[self::UNIT_VALUE]);
        $this->assertNull($row[self::TOTAL_VALUE]);
        $this->assertNull($row[self::BOOK_VALUE]);
        $this->assertNull($row[self::ACQUIRED_ON]);
    }

    public function test_an_item_worth_more_than_an_integer_holds_never_breaks_the_export(): void
    {
        // Out of range only with absurd data, but never a float nor an error: the most units an
        // integer column holds in PostgreSQL times the largest unit value
        $this->anItem(['quantity' => 2_147_483_647, 'unit_value' => '9999999999.99']);

        $row = $this->rows($this->currentTable())[0];

        $this->assertSame('Fuera de rango', $row[self::TOTAL_VALUE]);
    }

    public function test_the_current_inventory_follows_the_query_given(): void
    {
        $this->anItem(['name' => 'Sillas']);
        $this->anItem(['name' => 'Mesa']);

        $rows = $this->rows($this->tables()->current(
            InventoryItemModel::query()->where('name', 'Mesa'),
            new DateTimeImmutable('2026-06-15'),
        ));

        $this->assertSame(['Mesa'], array_column($rows, self::NAME));
    }

    public function test_the_current_inventory_is_named_by_the_day(): void
    {
        $this->assertSame('inventario-2026-06-15', $this->currentTable()->fileName);
    }

    public function test_a_closing_is_exported_from_its_copy_even_after_the_items_change(): void
    {
        $item = $this->anItem(['name' => 'Mesa de juego', 'quantity' => 2, 'unit_value' => '50.00']);
        $closing = $this->closingWithCopyOf($item);

        $item->update(['name' => 'Mesa renombrada', 'quantity' => 0, 'unit_value' => '75.00']);
        InventoryCategoryModel::query()->whereKey($item->category_id)->update(['name' => 'Otra categoría']);

        $table = $this->tables()->closing($closing);
        $row = $this->rows($table)[0];

        $this->assertSame('inventario-ejercicio-2025', $table->fileName);
        $this->assertSame($this->currentTable()->headers, $table->headers);
        $this->assertSame('Mesa de juego', $row[self::NAME]);
        $this->assertSame('Mobiliario', $row[self::CATEGORY]);
        $this->assertSame('Local', $row[self::LOCATION]);
        $this->assertSame(2, $row[self::UNITS]);
        $this->assertSame(5_000, $this->cents($row[self::UNIT_VALUE]));
        $this->assertSame(10_000, $this->cents($row[self::TOTAL_VALUE]));
        $this->assertSame('2025-01-10', $row[self::ACQUIRED_ON] instanceof DateTimeInterface ? $row[self::ACQUIRED_ON]->format('Y-m-d') : null);
    }

    public function test_a_closing_lists_its_copy_by_category_and_name_only(): void
    {
        $closing = $this->aClosing();
        $other = $this->aClosing(['label' => 'Otro', 'closed_on' => '2024-12-31', 'status' => 'approved']);
        $this->copy($closing, ['name' => 'Sillas', 'category_name' => 'Mobiliario']);
        $this->copy($closing, ['name' => 'Dados', 'category_name' => 'Juegos']);
        $this->copy($closing, ['name' => 'Armario', 'category_name' => 'Mobiliario', 'unit_value' => null, 'total_value_cents' => null]);
        $this->copy($other, ['name' => 'De otro cierre']);

        $rows = $this->rows($this->tables()->closing($closing));

        $this->assertSame(['Dados', 'Armario', 'Sillas'], array_column($rows, self::NAME));
        $this->assertNull($rows[1][self::UNIT_VALUE]);
        $this->assertNull($rows[1][self::TOTAL_VALUE]);
    }

    public function test_the_spreadsheet_writes_numbers_dates_blanks_and_guarded_texts(): void
    {
        $this->anItem([
            'name' => '=HYPERLINK("http://example.test","Clic")',
            'description' => '@SUM(A1)',
            'quantity' => 3,
            'acquired_on' => '2025-03-01',
            'unit_value' => '12.50',
            'voucher_reference' => '-1',
            'encumbrances' => "\t=1",
        ]);
        $this->anItem(['name' => 'Sin valor', 'description' => 'Mesa, -2 sillas', 'unit_value' => null, 'acquired_on' => null]);

        $bytes = (new XlsxInventoryExport)->bytes($this->currentTable());
        $rows = $this->readXlsx($bytes);

        // Amounts are shown with two decimals and days as days
        $styles = $this->parts($bytes)['xl/styles.xml'];
        // «#,##0.00» is a format every spreadsheet knows by its number, 4
        $this->assertStringContainsString('numFmtId="4"', $styles);
        $this->assertStringContainsString('formatCode="dd/mm/yyyy"', $styles);

        $this->assertSame('Nombre', $rows[0][self::NAME]->getValue());
        $valued = $rows[1];
        $this->assertInstanceOf(StringCell::class, $valued[self::NAME]);
        $this->assertSame('\'=HYPERLINK("http://example.test","Clic")', $valued[self::NAME]->getValue());
        $this->assertSame("'@SUM(A1)", $valued[self::DESCRIPTION]->getValue());
        $this->assertSame("'-1", $valued[self::VOUCHER]->getValue());
        $this->assertSame("'\t=1", $valued[self::ENCUMBRANCES]->getValue());
        $this->assertInstanceOf(NumericCell::class, $valued[self::UNITS]);
        $this->assertEquals(3, $valued[self::UNITS]->getValue());
        $this->assertInstanceOf(NumericCell::class, $valued[self::UNIT_VALUE]);
        $this->assertEqualsWithDelta(12.5, $valued[self::UNIT_VALUE]->getValue(), 0.000001);
        $this->assertEqualsWithDelta(37.5, $valued[self::TOTAL_VALUE]->getValue(), 0.000001);
        $this->assertInstanceOf(DateTimeCell::class, $valued[self::ACQUIRED_ON]);
        $this->assertSame('2025-03-01', $valued[self::ACQUIRED_ON]->getValue()->format('Y-m-d'));

        $unvalued = $rows[2];
        $this->assertSame('Sin valor', $unvalued[self::NAME]->getValue());
        // A cell of a workbook is never split: only its start matters
        $this->assertSame('Mesa, -2 sillas', $unvalued[self::DESCRIPTION]->getValue());
        $this->assertTrue($this->isBlank($unvalued[self::UNIT_VALUE] ?? null));
        $this->assertTrue($this->isBlank($unvalued[self::TOTAL_VALUE] ?? null));
        $this->assertTrue($this->isBlank($unvalued[self::ACQUIRED_ON] ?? null));

        foreach ($rows as $row) {
            foreach ($row as $cell) {
                $this->assertNotInstanceOf(FormulaCell::class, $cell);
            }
        }
    }

    /**
     * Whoever opens it, or an office that receives it, reads which document it is and nobody's name
     */
    public function test_the_properties_of_the_spreadsheet_say_which_document_it_is_and_nothing_else(): void
    {
        $this->anItem();

        $parts = $this->parts((new XlsxInventoryExport)->bytes($this->currentTable()));

        foreach ($parts as $name => $part) {
            $this->assertDoesNotMatchRegularExpression('/openspout|untitled/i', $part, $name);
        }
        $this->assertSame(
            ['Inventario 15/06/2026', '', '', ''],
            [$this->property($parts, 'title'), $this->property($parts, 'creator'), $this->property($parts, 'lastModifiedBy'), $this->property($parts, 'Application', 'docProps/app.xml')],
        );
    }

    public function test_the_label_of_a_closing_never_breaks_its_spreadsheet(): void
    {
        $closing = $this->aClosing(['label' => "Dados \u{1}& <b>tablero</b>\u{FFFE}\u{FFFF}\x1F\n2025"]);
        $table = $this->tables()->closing($closing);

        $parts = $this->parts((new XlsxInventoryExport)->bytes($table));

        $this->assertSame('Inventario "Dados & <b>tablero</b> 2025"', $this->property($parts, 'title'));
        $this->assertSame('inventario-dados-b-tablero-b-2025', $table->fileName);
    }

    public function test_a_spreadsheet_that_cannot_be_written_fails_as_a_runtime_error(): void
    {
        $this->anItem();
        $folder = sys_get_temp_dir().'/inventory-export-missing-'.uniqid();

        $this->expectException(RuntimeException::class);

        (new XlsxInventoryExport($folder))->bytes($this->currentTable());
    }

    public function test_the_csv_is_for_spreadsheets_in_spanish(): void
    {
        $this->anItem([
            'name' => '+34 600',
            'description' => "Línea uno\nLínea dos; con punto y coma",
            'quantity' => 1234,
            'acquired_on' => '2025-03-01',
            'unit_value' => '1234.50',
        ]);
        $this->anItem(['name' => 'Sin valor', 'unit_value' => null, 'acquired_on' => null]);

        $csv = (new CsvInventoryExport)->bytes($this->currentTable());

        $this->assertStringStartsWith("\u{FEFF}Nombre;Descripción;Categoría;", $csv);
        $lines = $this->csvRows($csv);
        $this->assertCount(3, $lines);
        $this->assertSame("'+34 600", $lines[1][self::NAME]);
        $this->assertSame("Línea uno\nLínea dos; con punto y coma", $lines[1][self::DESCRIPTION]);
        $this->assertSame('1234', $lines[1][self::UNITS]);
        $this->assertSame('01/03/2025', $lines[1][self::ACQUIRED_ON]);
        // Decimal comma and no thousands separator: Spanish Excel reads it as a number
        $this->assertSame('1234,50', $lines[1][self::UNIT_VALUE]);
        $this->assertSame('1523373,00', $lines[1][self::TOTAL_VALUE]);
        $this->assertSame('', $lines[2][self::UNIT_VALUE]);
        $this->assertSame('', $lines[2][self::TOTAL_VALUE]);
        $this->assertSame('', $lines[2][self::ACQUIRED_ON]);
    }

    /**
     * The file uses `;`, but whoever opens it may split it by another separator
     */
    public function test_no_cell_of_the_csv_is_a_formula_however_it_is_split(): void
    {
        $this->anItem([
            'name' => 'x,=1+1',
            'description' => "x\n@SUM(A1)",
            'voucher_reference' => 'x;-1+1',
            'encumbrances' => "x\t+1+1",
        ]);

        $csv = (new CsvInventoryExport)->bytes($this->currentTable());

        foreach ([';', ',', "\t"] as $separator) {
            foreach ($this->csvRows($csv, $separator) as $row) {
                foreach ($row as $cell) {
                    $this->assertDoesNotMatchRegularExpression('/^[ "]*[=+\-@]/', (string) $cell);
                }
            }
        }

        $item = $this->csvRows($csv)[1];
        $this->assertSame(
            ["x,'=1+1", "x\n'@SUM(A1)", "x;'-1+1", "x\t'+1+1"],
            [$item[self::NAME], $item[self::DESCRIPTION], $item[self::VOUCHER], $item[self::ENCUMBRANCES]],
        );
    }

    private function tables(): InventoryExportTables
    {
        return app(InventoryExportTables::class);
    }

    private function currentTable(): ExportTable
    {
        return $this->tables()->current(InventoryItemModel::query()->orderBy('name'), new DateTimeImmutable('2026-06-15'));
    }

    /**
     * @return list<list<mixed>>
     */
    private function rows(ExportTable $table): array
    {
        $rows = [];

        foreach ($table->rows as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    private function cents(mixed $amount): ?int
    {
        return $amount instanceof Money ? $amount->cents : null;
    }

    private function closingWithCopyOf(InventoryItemModel $item): InventoryClosingModel
    {
        $closing = $this->anApprovedClosing('2025-12-31');
        $this->copy($closing, [
            'item_id' => $item->id,
            'name' => $item->name,
            'quantity' => 2,
            'unit_value' => '50.00',
            'total_value_cents' => 10_000,
        ]);

        return $closing;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function copy(InventoryClosingModel $closing, array $attributes = []): InventoryClosingItemModel
    {
        return InventoryClosingItemModel::query()->create([
            'closing_id' => $closing->id,
            'name' => 'Sillas plegables',
            'category_name' => 'Mobiliario',
            'location_name' => 'Local',
            'quantity' => 2,
            'condition' => 'good',
            'acquisition_type' => 'purchase',
            'acquired_on' => '2025-01-10',
            'unit_value' => '50.00',
            'total_value_cents' => 10_000,
            ...$attributes,
        ]);
    }

    /**
     * @return list<array<int, Cell>>
     */
    private function readXlsx(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'inventory-export-test-');
        $this->assertIsString($path);
        file_put_contents($path, $bytes);

        $options = new Options;
        $options->SHOULD_FORMAT_DATES = false;
        $reader = new Reader($options);
        $reader->open($path);
        $rows = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->getCells();
                }

                break;
            }
        } finally {
            $reader->close();
            unlink($path);
        }

        return $rows;
    }

    /**
     * What a workbook is made of, by name
     *
     * @return array<string, string>
     */
    private function parts(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'inventory-export-test-');
        $this->assertIsString($path);
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $parts = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $parts[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
        }

        $zip->close();
        unlink($path);

        return $parts;
    }

    /**
     * One of its properties, as whoever opens it reads it
     *
     * @param  array<string, string>  $parts
     */
    private function property(array $parts, string $name, string $part = 'docProps/core.xml'): string
    {
        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($parts[$part]), 'It cannot be opened');

        return (string) $document->getElementsByTagNameNS('*', $name)->item(0)?->textContent;
    }

    private function isBlank(?Cell $cell): bool
    {
        return ! $cell instanceof Cell || $cell instanceof EmptyCell || $cell->getValue() === '' || $cell->getValue() === null;
    }

    /**
     * @return list<list<string>>
     */
    private function csvRows(string $csv, string $separator = ';'): array
    {
        $stream = fopen('php://temp', 'r+b');
        $this->assertIsResource($stream);
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $rows = [];

        while (($row = fgetcsv($stream, separator: $separator, escape: '')) !== false) {
            /** @var list<string> $row */
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Export;

use App\Application\Spreadsheets\FormulaGuard;
use DateTimeInterface;
use Illuminate\Support\Str;
use Modules\Inventory\Domain\ValueObjects\Money;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Excel through openspout, which the core already installs. Every text is a string cell, guarded
 * as the CSV is (openspout's Cell::fromValue() would make a formula of a text starting with «=»);
 * amounts are numbers shown with two decimals, days are dates and missing values blank. Any
 * failure of openspout comes out as a RuntimeException, and the writer is always closed, so its
 * temporary parts never stay behind.
 */
final readonly class XlsxInventoryExport
{
    public const string AMOUNT_FORMAT = '#,##0.00';

    public const string DATE_FORMAT = 'dd/mm/yyyy';

    private const float NAME_WIDTH = 40.0;

    private const float TEXT_WIDTH = 24.0;

    /** What XML cannot hold, however it is escaped */
    private const string NOT_IN_XML = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u';

    /**
     * @param  string|null  $temporaryFolder  where openspout writes the workbook's parts; the system's by default
     */
    public function __construct(
        private ?string $temporaryFolder = null,
    ) {}

    /**
     * @throws RuntimeException when the file cannot be written
     */
    public function bytes(ExportTable $table): string
    {
        $path = tempnam(sys_get_temp_dir(), 'inventory-export-');

        if ($path === false) {
            throw new RuntimeException('No temporary file for the export');
        }

        try {
            $this->writeTo($path, $table);
            $bytes = file_get_contents($path);
        } catch (OpenSpoutException $exception) {
            throw new RuntimeException('The export could not be written', previous: $exception);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('The export was not written');
        }

        return $bytes;
    }

    private function writeTo(string $path, ExportTable $table): void
    {
        $options = new Options;
        // The ones left out would go with the name of openspout, which escapes the title itself
        $options->setProperties(new Properties(title: $this->oneLine($table->title), application: null, creator: null, lastModifiedBy: null));

        if ($this->temporaryFolder !== null) {
            $options->setTempFolder($this->temporaryFolder);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);

        try {
            $this->writeSheet($writer, $table);
        } finally {
            // Also after a failure: closing removes the temporary parts
            $writer->close();
        }
    }

    private function oneLine(string $text): string
    {
        return Str::squish((string) preg_replace(self::NOT_IN_XML, '', mb_scrub($text)));
    }

    private function writeSheet(Writer $writer, ExportTable $table): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName((string) __('inventory::messages.export.sheet'));
        // The headers stay in view while scrolling
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));

        // Widths must be set before the first row is written
        foreach (array_keys($table->headers) as $index) {
            $sheet->setColumnWidth($index < 2 ? self::NAME_WIDTH : self::TEXT_WIDTH, $index + 1);
        }

        $writer->addRow(new Row(
            array_map(static fn (string $header): Cell => new StringCell(FormulaGuard::neutralise($header), null), $table->headers),
            (new Style)->setFontBold(),
        ));

        $amount = (new Style)->setFormat(self::AMOUNT_FORMAT);
        $date = (new Style)->setFormat(self::DATE_FORMAT);

        foreach ($table->rows as $values) {
            $writer->addRow(new Row(array_map(
                static fn (string|int|Money|DateTimeInterface|null $value): Cell => match (true) {
                    $value === null => new EmptyCell(null, null),
                    is_string($value) => new StringCell(FormulaGuard::neutralise($value), null),
                    is_int($value) => new NumericCell($value, null),
                    $value instanceof Money => new NumericCell($value->cents / 100, $amount),
                    default => new DateTimeCell($value, $date),
                },
                $values,
            )));
        }
    }
}

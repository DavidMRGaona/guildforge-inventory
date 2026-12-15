<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Export;

use DateTimeInterface;
use Modules\Inventory\Domain\ValueObjects\Money;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Excel through openspout, which the core already installs. Every text is a string cell, guarded
 * as the CSV is (openspout's Cell::fromValue() would make a formula of a text starting with «=»);
 * amounts are numbers shown with two decimals, days are dates and missing values blank.
 */
final class XlsxInventoryExport
{
    public const string AMOUNT_FORMAT = '#,##0.00';

    public const string DATE_FORMAT = 'dd/mm/yyyy';

    private const float NAME_WIDTH = 40.0;

    private const float TEXT_WIDTH = 24.0;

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
        $writer = new Writer;
        $writer->openToFile($path);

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

        $writer->close();
    }
}

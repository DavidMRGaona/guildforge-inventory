<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Export;

use App\Application\Spreadsheets\FormulaGuard;
use DateTimeInterface;
use Modules\Inventory\Domain\ValueObjects\Money;
use RuntimeException;

/**
 * CSV for spreadsheets in Spanish: UTF-8 with BOM, so accents read right, and `;` as separator,
 * as Excel expects with Spanish regional settings. Amounts with a decimal comma and no thousands
 * separator and days as dd/mm/yyyy, so it reads them as numbers and dates; missing values empty.
 */
final class CsvInventoryExport
{
    private const string SEPARATOR = ';';

    /**
     * @param  resource  $output
     */
    public function write(ExportTable $table, $output): void
    {
        fwrite($output, "\u{FEFF}");
        fputcsv($output, array_map(FormulaGuard::neutraliseInCsv(...), $table->headers), self::SEPARATOR, escape: '');

        foreach ($table->rows as $values) {
            fputcsv($output, array_map($this->text(...), $values), self::SEPARATOR, escape: '');
        }
    }

    /**
     * @throws RuntimeException when no temporary stream can be opened
     */
    public function bytes(ExportTable $table): string
    {
        $stream = fopen('php://temp', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('No temporary stream for the export');
        }

        try {
            $this->write($table, $stream);
            rewind($stream);

            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    private function text(string|int|Money|DateTimeInterface|null $value): string
    {
        return match (true) {
            $value === null => '',
            is_string($value) => FormulaGuard::neutraliseInCsv($value),
            is_int($value) => (string) $value,
            $value instanceof Money => $value->format(',', ''),
            default => $value->format('d/m/Y'),
        };
    }
}

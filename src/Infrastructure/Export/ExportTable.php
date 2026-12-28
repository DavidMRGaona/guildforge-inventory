<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Export;

use DateTimeInterface;
use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * A sheet to download: headers, rows, the file's name without extension and which document it is,
 * as it reads and with nobody's name, for the properties of a workbook. Each value says what
 * kind of cell it is: a text (string), a count (int), an amount (Money), a calendar day
 * (DateTimeInterface) or nothing (null, a blank cell, never 0).
 */
final readonly class ExportTable
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<int, list<string|int|Money|DateTimeInterface|null>>  $rows  read in batches
     */
    public function __construct(
        public array $headers,
        public iterable $rows,
        public string $fileName,
        public string $title,
    ) {}
}

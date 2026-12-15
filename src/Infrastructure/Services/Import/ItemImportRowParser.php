<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services\Import;

use App\Application\Spreadsheets\DTOs\SpreadsheetRowDTO;
use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\Import\ItemImportProblemDTO;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\ImportColumn;
use Modules\Inventory\Domain\Enums\ImportProblem;
use Modules\Inventory\Domain\ValueObjects\Barcode;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * Reads one row of a file into an item's values, with the same limits the panel's form has.
 * Each problem names the row and the column; what the cell holds stays in the file.
 */
final class ItemImportRowParser
{
    /** @var list<ItemImportProblemDTO> */
    private array $problems = [];

    private function __construct(
        private readonly SpreadsheetRowDTO $row,
        private readonly ItemImportHeaders $headers,
    ) {}

    /**
     * @param  DateTimeImmutable  $today  in the display zone: no acquisition date may come after it
     */
    public static function parse(SpreadsheetRowDTO $row, ItemImportHeaders $headers, DateTimeImmutable $today): ParsedImportRow
    {
        $parser = new self($row, $headers);

        $name = $parser->text(ImportColumn::Name, ItemDetails::NAME_MAX_LENGTH, required: true);
        $description = $parser->text(ImportColumn::Description, ItemDetails::DESCRIPTION_MAX_LENGTH);
        $category = $parser->catalogueName(ImportColumn::Category);
        $location = $parser->catalogueName(ImportColumn::Location);
        $quantity = $parser->quantity();
        $condition = $parser->choice(ImportColumn::Condition, ItemImportNames::conditionFor(...), ImportProblem::UnknownCondition);
        $acquisitionType = $parser->choice(ImportColumn::AcquisitionType, ItemImportNames::acquisitionTypeFor(...), ImportProblem::UnknownAcquisitionType);
        $acquiredOn = $parser->date($today);
        $unitValue = $parser->unitValue($quantity);
        $voucherReference = $parser->text(ImportColumn::VoucherReference, ItemDetails::VOUCHER_MAX_LENGTH);
        $bookValue = $parser->amount(ImportColumn::BookValue);
        $encumbrances = $parser->text(ImportColumn::Encumbrances, ItemDetails::ENCUMBRANCES_MAX_LENGTH);
        $notes = $parser->text(ImportColumn::Notes, ItemDetails::NOTES_MAX_LENGTH);
        $barcode = $parser->barcode();

        return new ParsedImportRow(
            number: $row->number,
            problems: $parser->problems,
            name: $name,
            description: $description,
            category: $category,
            location: $location,
            quantity: $quantity,
            condition: $condition,
            acquisitionType: $acquisitionType,
            acquiredOn: $acquiredOn,
            unitValue: $unitValue,
            voucherReference: $voucherReference,
            bookValue: $bookValue,
            encumbrances: $encumbrances,
            notes: $notes,
            barcode: $barcode,
        );
    }

    /**
     * The cell as the item stores texts: without surrounding spaces, empty as none
     */
    private function cell(ImportColumn $column): string
    {
        $header = $this->headers->headerOf($column);

        return $header === null ? '' : CatalogueName::normalise($this->row->value($header) ?? '');
    }

    private function text(ImportColumn $column, int $max, bool $required = false): ?string
    {
        $text = $this->cell($column);

        if ($text === '') {
            if ($required) {
                $this->refuse($column, ImportProblem::Required);
            }

            return null;
        }

        if (mb_strlen($text) > $max) {
            $this->refuse($column, ImportProblem::TooLong, $max);

            return null;
        }

        return $text;
    }

    private function catalogueName(ImportColumn $column): ?CatalogueName
    {
        $name = $this->text($column, CatalogueName::MAX_LENGTH, required: true);

        return $name === null ? null : CatalogueName::fromString($name);
    }

    private function quantity(): ?int
    {
        $text = $this->cell(ImportColumn::Quantity);

        if ($text === '') {
            $this->refuse(ImportColumn::Quantity, ImportProblem::Required);

            return null;
        }

        if (preg_match('/^\d+$/D', $text) !== 1) {
            $this->refuse(ImportColumn::Quantity, ImportProblem::NotAWholeNumber);

            return null;
        }

        // Compared as text first, so a number too long for an integer is out of range too
        $digits = ltrim($text, '0');
        $units = strlen($digits) > strlen((string) InventoryItem::MAX_UNITS) ? null : (int) $digits;

        if ($units === null || $units < 1 || $units > InventoryItem::MAX_UNITS) {
            $this->refuse(ImportColumn::Quantity, ImportProblem::UnitsOutOfRange);

            return null;
        }

        return $units;
    }

    /**
     * @template T
     *
     * @param  callable(string): (T|null)  $find
     * @return T|null
     */
    private function choice(ImportColumn $column, callable $find, ImportProblem $unknown): mixed
    {
        $text = $this->cell($column);

        if ($text === '') {
            $this->refuse($column, ImportProblem::Required);

            return null;
        }

        $choice = $find($text);

        if ($choice === null) {
            $this->refuse($column, $unknown);
        }

        return $choice;
    }

    /**
     * AAAA-MM-DD, as an `.xlsx` date arrives, or DD/MM/AAAA, as people write it; empty is unknown
     */
    private function date(DateTimeImmutable $today): ?DateTimeImmutable
    {
        $text = $this->cell(ImportColumn::AcquiredOn);

        if ($text === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $text, $parts) === 1) {
            [$year, $month, $day] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#D', $text, $parts) === 1) {
            [$day, $month, $year] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        } else {
            $this->refuse(ImportColumn::AcquiredOn, ImportProblem::NotADate);

            return null;
        }

        if (! checkdate($month, $day, $year)) {
            $this->refuse(ImportColumn::AcquiredOn, ImportProblem::NotADate);

            return null;
        }

        $date = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));

        // Calendar days compared as written: today is the display zone's
        if ($date->format('Y-m-d') > $today->format('Y-m-d')) {
            $this->refuse(ImportColumn::AcquiredOn, ImportProblem::FutureDate);

            return null;
        }

        return $date;
    }

    /**
     * The value of one unit, when the item's total (times its quantity) still fits in an amount:
     * compared by division, so no product is ever computed past what an integer holds
     */
    private function unitValue(?int $quantity): ?Money
    {
        $value = $this->amount(ImportColumn::UnitValue);

        if ($value instanceof Money && $quantity !== null && $value->cents > intdiv(Money::MAX_CENTS, $quantity)) {
            $this->refuse(ImportColumn::UnitValue, ImportProblem::AmountTooHigh);

            return null;
        }

        return $value;
    }

    /**
     * Euros with a comma or a point before at most two decimals, no sign and no thousands
     * separator; empty is unvalued. Checked by Money itself, so the import and the form agree.
     */
    private function amount(ImportColumn $column): ?Money
    {
        $text = $this->cell($column);

        if ($text === '') {
            return null;
        }

        $decimal = str_replace(',', '.', $text);

        if (! Money::isDecimal($decimal)) {
            $this->refuse($column, ImportProblem::NotAnAmount);

            return null;
        }

        try {
            return Money::fromDecimal($decimal);
        } catch (InvalidArgumentException) {
            $this->refuse($column, ImportProblem::NotAnAmount);

            return null;
        }
    }

    /**
     * As the form reads it: spaces and hyphens ignored, the check digit checked; empty is none.
     * A sheet that keeps the code as a number drops a leading 0: seven digits (an EAN-8) or
     * eleven (a UPC-A) are read again with it, and taken only if the check digit then holds.
     */
    private function barcode(): ?Barcode
    {
        $text = $this->cell(ImportColumn::Barcode);

        if ($text === '') {
            return null;
        }

        $barcode = Barcode::tryFrom($text)
            ?? (preg_match('/^(\d{7}|\d{11})$/D', $text) === 1 ? Barcode::tryFrom('0'.$text) : null);

        if (! $barcode instanceof Barcode) {
            $this->refuse(ImportColumn::Barcode, ImportProblem::NotABarcode);
        }

        return $barcode;
    }

    private function refuse(ImportColumn $column, ImportProblem $problem, ?int $max = null): void
    {
        $this->problems[] = new ItemImportProblemDTO($this->row->number, $column, $problem, $max);
    }
}

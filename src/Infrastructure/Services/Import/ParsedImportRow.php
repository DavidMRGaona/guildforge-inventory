<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services\Import;

use DateTimeImmutable;
use Modules\Inventory\Application\DTOs\Import\ItemImportProblemDTO;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\ValueObjects\Barcode;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * A row of a file read into an item's values. A cell with a problem leaves its value null and
 * says why in `problems`; a row is imported only without any.
 */
final readonly class ParsedImportRow
{
    /**
     * @param  list<ItemImportProblemDTO>  $problems
     */
    public function __construct(
        public int $number,
        public array $problems,
        public ?string $name,
        public ?string $description,
        public ?CatalogueName $category,
        public ?CatalogueName $location,
        public ?int $quantity,
        public ?ItemCondition $condition,
        public ?AcquisitionType $acquisitionType,
        public ?DateTimeImmutable $acquiredOn,
        public ?Money $unitValue,
        public ?string $voucherReference,
        public ?Money $bookValue,
        public ?string $encumbrances,
        public ?string $notes,
        public ?Barcode $barcode = null,
    ) {}

    public function isValid(): bool
    {
        return $this->problems === [];
    }
}

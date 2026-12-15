<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\ValueObjects;

use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\ItemCondition;

/**
 * What describes an item and may be corrected later: everything but its location and its
 * quantities, which only movements change. Texts are stored without surrounding spaces and a
 * blank optional text is none. A missing acquisition date or unit value means unknown, never 0,
 * and an item without a barcode simply has none.
 */
final readonly class ItemDetails
{
    public const int NAME_MAX_LENGTH = 150;

    public const int DESCRIPTION_MAX_LENGTH = 2000;

    public const int VOUCHER_MAX_LENGTH = 100;

    public const int ENCUMBRANCES_MAX_LENGTH = 500;

    public const int NOTES_MAX_LENGTH = 2000;

    public string $name;

    public ?string $description;

    public ?DateTimeImmutable $acquiredOn;

    public ?string $voucherReference;

    public ?string $encumbrances;

    public ?string $notes;

    public ?string $imagePublicId;

    /**
     * @throws InvalidArgumentException when the name is blank or a text is too long
     */
    public function __construct(
        string $name,
        ?string $description,
        public string $categoryId,
        public ItemCondition $condition,
        public AcquisitionType $acquisitionType,
        ?DateTimeImmutable $acquiredOn,
        public ?Money $unitValue,
        ?string $voucherReference,
        public ?Money $bookValue,
        ?string $encumbrances,
        ?string $notes,
        ?string $imagePublicId,
        public ?Barcode $barcode = null,
    ) {
        $name = CatalogueName::normalise($name);

        if ($name === '') {
            throw new InvalidArgumentException('An item needs a name');
        }

        $this->name = $this->limited($name, self::NAME_MAX_LENGTH, 'name');
        $this->description = $this->optional($description, self::DESCRIPTION_MAX_LENGTH, 'description');
        // A calendar day: the time of day never counts
        $this->acquiredOn = $acquiredOn?->setTime(0, 0);
        $this->voucherReference = $this->optional($voucherReference, self::VOUCHER_MAX_LENGTH, 'voucher reference');
        $this->encumbrances = $this->optional($encumbrances, self::ENCUMBRANCES_MAX_LENGTH, 'encumbrances');
        $this->notes = $this->optional($notes, self::NOTES_MAX_LENGTH, 'notes');
        $this->imagePublicId = $this->optional($imagePublicId, PHP_INT_MAX, 'image');
    }

    /**
     * Each field stored as a plain value, by the column it is kept in: dates as "Y-m-d", amounts
     * as "1234.50", choices by their value
     *
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'category_id' => $this->categoryId,
            'condition' => $this->condition->value,
            'acquisition_type' => $this->acquisitionType->value,
            'acquired_on' => $this->acquiredOn?->format('Y-m-d'),
            'unit_value' => $this->unitValue?->toDecimal(),
            'voucher_reference' => $this->voucherReference,
            'book_value' => $this->bookValue?->toDecimal(),
            'encumbrances' => $this->encumbrances,
            'notes' => $this->notes,
            'image_public_id' => $this->imagePublicId,
            'barcode' => $this->barcode?->value,
        ];
    }

    /**
     * The fields that differ from $before, each with its value before and after
     *
     * @return array<string, array{from: string|null, to: string|null}>
     */
    public function differencesFrom(self $before): array
    {
        $old = $before->toArray();
        $changes = [];

        foreach ($this->toArray() as $field => $value) {
            if ($old[$field] !== $value) {
                $changes[$field] = ['from' => $old[$field], 'to' => $value];
            }
        }

        return $changes;
    }

    private function limited(string $text, int $max, string $what): string
    {
        if (mb_strlen($text) > $max) {
            throw new InvalidArgumentException(sprintf('The %s of an item has at most %d characters', $what, $max));
        }

        return $text;
    }

    private function optional(?string $text, int $max, string $what): ?string
    {
        $text = CatalogueName::normalise((string) $text);

        return $text === '' ? null : $this->limited($text, $max, $what);
    }
}

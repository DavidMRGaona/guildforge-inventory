<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * The barcode printed on an item: EAN-13, EAN-8, UPC-A, ISBN-13 or ISBN-10, typed or read by a
 * camera, with spaces and hyphens ignored and its check digit checked. Kept in one form, so one
 * product is always the same code: an ISBN-10 as its ISBN-13 (978 before it) and a UPC-A as its
 * EAN-13 (0 before it). Several items may carry the same code: each purchase is its own item.
 */
final readonly class Barcode
{
    /** Longest text read, separators included: an ISBN-13 with every hyphen has 17 */
    public const int MAX_TYPED_LENGTH = 32;

    /** Longest code kept (EAN-13) */
    public const int MAX_LENGTH = 13;

    /** EAN-13 prefixes of books */
    private const array ISBN_PREFIXES = ['978', '979'];

    private function __construct(public string $value) {}

    /**
     * @throws InvalidArgumentException when it is none of the codes accepted, or its check digit is wrong
     */
    public static function fromString(string $typed): self
    {
        return self::tryFrom($typed) ?? throw new InvalidArgumentException('Not an EAN-13, EAN-8, UPC-A or ISBN barcode');
    }

    public static function tryFrom(string $typed): ?self
    {
        if (strlen($typed) > self::MAX_TYPED_LENGTH) {
            return null;
        }

        $code = str_replace([' ', '-'], '', trim($typed));

        // ASCII digits only, but for the X an ISBN-10 may end in
        if (preg_match('/^\d{9}[\dXx]$/D', $code) === 1) {
            return self::fromIsbn10(strtoupper($code));
        }

        if (preg_match('/^(\d{8}|\d{12}|\d{13})$/D', $code) !== 1) {
            return null;
        }

        // A UPC-A is the EAN-13 with a 0 before it: the same check digit
        $code = strlen($code) === 12 ? '0'.$code : $code;

        return self::hasEanCheckDigit($code) ? new self($code) : null;
    }

    /**
     * A book: an EAN-13 of the 978 or 979 prefix, as every ISBN is kept
     */
    public function isIsbn(): bool
    {
        return strlen($this->value) === 13 && in_array(substr($this->value, 0, 3), self::ISBN_PREFIXES, true);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * The ISBN-10's own check digit first (weights 10 to 1, modulo 11, X for 10), then its ISBN-13
     */
    private static function fromIsbn10(string $code): ?self
    {
        $sum = 0;

        for ($position = 0; $position < 10; $position++) {
            $digit = $code[$position] === 'X' ? 10 : (int) $code[$position];
            $sum += (10 - $position) * $digit;
        }

        if ($sum % 11 !== 0) {
            return null;
        }

        $body = '978'.substr($code, 0, 9);

        return new self($body.self::eanCheckDigit($body));
    }

    /**
     * EAN-8 and EAN-13 alike: from the right, weights 3 and 1 alternating, the last digit the check
     */
    private static function hasEanCheckDigit(string $code): bool
    {
        return self::eanCheckDigit(substr($code, 0, -1)) === substr($code, -1);
    }

    private static function eanCheckDigit(string $body): string
    {
        $sum = 0;
        $digits = strrev($body);

        for ($position = 0, $length = strlen($digits); $position < $length; $position++) {
            $sum += (int) $digits[$position] * ($position % 2 === 0 ? 3 : 1);
        }

        return (string) ((10 - $sum % 10) % 10);
    }
}

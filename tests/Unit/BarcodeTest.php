<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use InvalidArgumentException;
use Modules\Inventory\Domain\ValueObjects\Barcode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The barcode of an item: EAN-13, EAN-8, UPC-A or ISBN-10/13, checked by its check digit and kept
 * in one form, so the same product read by a camera or typed by hand is the same code
 */
final class BarcodeTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function valid(): array
    {
        return [
            'EAN-13' => ['8436990364051', '8436990364051'],
            'EAN-13 from Germany' => ['4006381333931', '4006381333931'],
            'EAN-8' => ['95042107', '95042107'],
            'another EAN-8' => ['50123452', '50123452'],
            'UPC-A as EAN-13' => ['036000291452', '0036000291452'],
            'another UPC-A' => ['012345678905', '0012345678905'],
            'ISBN-13' => ['9788445071793', '9788445071793'],
            'ISBN-13 with hyphens' => ['978-84-450-7179-3', '9788445071793'],
            'ISBN-13 with spaces' => [' 978 0 306 40615 7 ', '9780306406157'],
            'ISBN-13 starting 979' => ['9791090000001', '9791090000001'],
            'ISBN-10 as ISBN-13' => ['0306406152', '9780306406157'],
            'ISBN-10 with hyphens' => ['0-306-40615-2', '9780306406157'],
            'ISBN-10 ending in X' => ['843760494X', '9788437604947'],
            'ISBN-10 ending in a small x' => ['080442957x', '9780804429573'],
        ];
    }

    #[DataProvider('valid')]
    public function test_a_valid_code_is_kept_in_its_normal_form(string $typed, string $stored): void
    {
        $this->assertSame($stored, Barcode::fromString($typed)->value);
        $this->assertSame($stored, Barcode::tryFrom($typed)?->value);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalid(): array
    {
        return [
            'EAN-13 with a wrong check digit' => ['8436990364052'],
            'EAN-8 with a wrong check digit' => ['95042108'],
            'UPC-A with a wrong check digit' => ['036000291453'],
            'ISBN-10 with a wrong check digit' => ['0306406153'],
            'ISBN-10 with X anywhere else' => ['03064X6152'],
            'too short' => ['1234567'],
            'nine digits' => ['123456789'],
            'eleven digits' => ['12345678901'],
            'fourteen digits' => ['12345678901234'],
            'letters' => ['ABCDEFGHIJKLM'],
            'empty' => [''],
            'only hyphens' => ['---'],
            'other separators' => ['978.84.450.7179.3'],
            'full-width digits' => ['９７８８４４５０７１７９３'],
            'a line break inside' => ["97884450\n71793"],
        ];
    }

    #[DataProvider('invalid')]
    public function test_anything_else_is_refused(string $typed): void
    {
        $this->assertNull(Barcode::tryFrom($typed));

        $this->expectException(InvalidArgumentException::class);
        Barcode::fromString($typed);
    }

    public function test_only_codes_of_the_book_prefixes_are_isbns(): void
    {
        $this->assertTrue(Barcode::fromString('9788445071793')->isIsbn());
        $this->assertTrue(Barcode::fromString('9791090000001')->isIsbn());
        $this->assertTrue(Barcode::fromString('0306406152')->isIsbn());
        $this->assertFalse(Barcode::fromString('8436990364051')->isIsbn());
        $this->assertFalse(Barcode::fromString('95042107')->isIsbn());
        $this->assertFalse(Barcode::fromString('036000291452')->isIsbn());
    }

    public function test_two_ways_of_writing_one_code_are_equal(): void
    {
        $this->assertTrue(Barcode::fromString('0-306-40615-2')->equals(Barcode::fromString('9780306406157')));
        $this->assertFalse(Barcode::fromString('9780306406157')->equals(Barcode::fromString('9788445071793')));
    }

    public function test_a_very_long_text_is_refused_before_reading_it(): void
    {
        $this->assertNull(Barcode::tryFrom(str_repeat('9', Barcode::MAX_TYPED_LENGTH + 1)));
        $this->assertNull(Barcode::tryFrom(str_repeat('-', 10_000).'9788445071793'));
    }
}

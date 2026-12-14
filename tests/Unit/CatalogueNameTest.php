<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use InvalidArgumentException;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use PHPUnit\Framework\TestCase;

final class CatalogueNameTest extends TestCase
{
    public function test_it_keeps_the_name_without_surrounding_spaces(): void
    {
        $this->assertSame('Material de juego', CatalogueName::fromString("  Material de juego \t")->value);
    }

    public function test_two_names_are_the_same_whatever_their_capitals_and_surrounding_spaces(): void
    {
        $this->assertTrue(CatalogueName::fromString('Álbumes')->sameAs(CatalogueName::fromString(' ÁLBUMES ')));
        $this->assertFalse(CatalogueName::fromString('Álbumes')->sameAs(CatalogueName::fromString('Álbum')));
        $this->assertSame('álbumes', CatalogueName::fromString('ÁLBUMES')->comparisonKey());
    }

    public function test_a_blank_name_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CatalogueName::fromString('   ');
    }

    public function test_a_name_of_eighty_characters_is_accepted_and_a_longer_one_refused(): void
    {
        $this->assertSame(80, mb_strlen(CatalogueName::fromString(str_repeat('ñ', 80))->value));

        $this->expectException(InvalidArgumentException::class);

        CatalogueName::fromString(str_repeat('ñ', 81));
    }
}

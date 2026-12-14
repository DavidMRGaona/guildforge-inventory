<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use InvalidArgumentException;
use Modules\Inventory\Domain\Entities\Location;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use PHPUnit\Framework\TestCase;

final class LocationTest extends TestCase
{
    public function test_the_description_is_trimmed_and_a_blank_one_is_none(): void
    {
        $location = new Location('id', CatalogueName::fromString('Local'), '  Planta baja  ', 1);
        $this->assertSame('Planta baja', $location->description);

        $location->describe("  \n ");
        $this->assertNull($location->description);

        $location->describe(null);
        $this->assertNull($location->description);
    }

    public function test_a_description_longer_than_five_hundred_characters_is_refused(): void
    {
        $location = new Location('id', CatalogueName::fromString('Local'), str_repeat('a', Location::DESCRIPTION_MAX_LENGTH), 1);
        $this->assertSame(500, mb_strlen((string) $location->description));

        $this->expectException(InvalidArgumentException::class);

        $location->describe(str_repeat('a', 501));
    }
}

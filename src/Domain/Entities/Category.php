<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Entities;

use Modules\Inventory\Domain\ValueObjects\CatalogueName;

/**
 * A category items are filed under («Material de juego», «Mobiliario»…), in the order the board
 * chose for the lists.
 */
final class Category
{
    public function __construct(
        public readonly string $id,
        public CatalogueName $name,
        public int $sort,
    ) {}

    public function rename(CatalogueName $name): void
    {
        $this->name = $name;
    }
}

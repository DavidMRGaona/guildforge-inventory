<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Entities;

use InvalidArgumentException;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;

/**
 * Where items are kept («Local», «Armario»…), with an optional description that helps find
 * them, in the order the board chose for the lists.
 */
final class Location
{
    public const int DESCRIPTION_MAX_LENGTH = 500;

    public private(set) ?string $description;

    public function __construct(
        public readonly string $id,
        public CatalogueName $name,
        ?string $description,
        public int $sort,
    ) {
        $this->describe($description);
    }

    public function rename(CatalogueName $name): void
    {
        $this->name = $name;
    }

    /**
     * Stored without surrounding spaces; a blank description is none
     *
     * @throws InvalidArgumentException when it is longer than DESCRIPTION_MAX_LENGTH
     */
    public function describe(?string $description): void
    {
        $description = CatalogueName::normalise((string) $description);

        if (mb_strlen($description) > self::DESCRIPTION_MAX_LENGTH) {
            throw new InvalidArgumentException('A location description has at most '.self::DESCRIPTION_MAX_LENGTH.' characters');
        }

        $this->description = $description === '' ? null : $description;
    }
}

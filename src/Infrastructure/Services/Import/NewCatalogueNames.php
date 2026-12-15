<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services\Import;

use Modules\Inventory\Domain\ValueObjects\CatalogueName;

/**
 * The categories or locations a file names that are not stored yet, each once, as first written.
 * Names are compared as the catalogues compare them: without capitals or surrounding spaces.
 */
final class NewCatalogueNames
{
    /** @var array<string, true> */
    private array $known = [];

    /** @var list<string> */
    private array $new = [];

    /**
     * @param  list<string>  $stored  the names stored now
     */
    public function __construct(array $stored)
    {
        foreach ($stored as $name) {
            $this->known[mb_strtolower(CatalogueName::normalise($name))] = true;
        }
    }

    public function note(?CatalogueName $name): void
    {
        if (! $name instanceof CatalogueName || isset($this->known[$name->comparisonKey()])) {
            return;
        }

        $this->known[$name->comparisonKey()] = true;
        $this->new[] = $name->value;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return $this->new;
    }
}

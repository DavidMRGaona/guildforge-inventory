<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Exceptions;

use RuntimeException;
use Throwable;

/**
 * An import that could not be written: nothing of it was kept. It carries no content of the
 * file, only the class of what stopped it.
 */
final class ItemImportFailedException extends RuntimeException
{
    private function __construct(public readonly string $cause)
    {
        parent::__construct(sprintf('The import could not be written (%s)', $cause));
    }

    public static function after(Throwable $cause): self
    {
        return new self($cause::class);
    }
}

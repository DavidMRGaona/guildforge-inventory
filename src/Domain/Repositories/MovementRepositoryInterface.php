<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Repositories;

use Modules\Inventory\Domain\Entities\Movement;

/**
 * Movements are only ever added: none is edited or deleted, except with the item they belong to
 */
interface MovementRepositoryInterface
{
    public function record(Movement $movement): void;
}

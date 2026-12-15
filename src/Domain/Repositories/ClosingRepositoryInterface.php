<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Repositories;

use DateTimeImmutable;
use Modules\Inventory\Domain\Entities\Closing;
use Modules\Inventory\Domain\Exceptions\ClosingRefusedException;
use Modules\Inventory\Domain\ValueObjects\ClosedItem;

interface ClosingRepositoryInterface
{
    public function find(string $id): ?Closing;

    /**
     * The closing, its row locked until the surrounding transaction ends
     */
    public function findForUpdate(string $id): ?Closing;

    /**
     * Stores a new closing with its copy of the items, both or neither
     *
     * @param  list<ClosedItem>  $items
     *
     * @throws ClosingRefusedException when another closing waits for approval or has its label,
     *                                 written meanwhile
     */
    public function add(Closing $closing, array $items): void;

    /**
     * Stores the approval of a closing
     */
    public function save(Closing $closing): void;

    /**
     * Deletes the closing and, with it, its copy of the items
     */
    public function delete(string $id): void;

    /**
     * The day of the last approved closing, if any is approved
     */
    public function lastApprovedClosedOn(): ?DateTimeImmutable;

    /**
     * The day of the last closing, approved or still waiting for approval, if there is any
     */
    public function lastClosedOn(): ?DateTimeImmutable;

    /**
     * Whether a closing waits for approval
     */
    public function anyUnapproved(): bool;

    /**
     * Whether a closing has this label, ignoring capitals and surrounding spaces
     */
    public function labelTaken(string $label): bool;

    /**
     * Whether any closing, approved or not, copied the item
     */
    public function anyHolds(string $itemId): bool;
}

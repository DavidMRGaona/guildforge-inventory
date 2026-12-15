<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Knowledge;

use App\Application\Knowledge\Contracts\KnowledgeCapabilityInterface;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Access\Gate;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

/**
 * The reader may open «Cierres del inventario»: what the closings policy decides for the list,
 * so a guide's button to it shows exactly to whoever the page lets in (`inventory.view_any` or
 * `inventory.close`)
 */
final readonly class SeesClosingsCapability implements KnowledgeCapabilityInterface
{
    public const string KEY = 'inventory.can_view_closings';

    public function __construct(private Gate $gate) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function passes(object $user): bool
    {
        return $user instanceof Authorizable && $this->gate->forUser($user)->allows('viewAny', InventoryClosingModel::class);
    }
}

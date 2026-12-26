<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Legal;

use App\Application\Legal\Contracts\AbstractPrivacyPolicyPieces;
use App\Application\Legal\DTOs\PolicyListItemDTO;
use App\Domain\Legal\Enums\PolicyListSlot;

/**
 * What the privacy policy says about the inventory (inventory#50). In Spanish and written here, as the policy is
 * only put together in Spanish. It has no dependencies: the core also asks for it while the module is off.
 *
 * All it keeps of a person is what they did: goods registered, movements, and closings made or approved.
 * Whoever keeps anything else goes over these texts too.
 */
final class InventoryPolicyPieces extends AbstractPrivacyPolicyPieces
{
    public function listItems(): array
    {
        return [
            new PolicyListItemDTO(PolicyListSlot::ManagedThings, 'el inventario y sus cierres'),
        ];
    }
}

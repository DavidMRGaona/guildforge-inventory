<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Legal;

use App\Application\Legal\Services\PrivacyPolicyAssemblerInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Inventory\Infrastructure\PersonalData\ActionsPersonalDataSource;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Legal\PrivacyPolicyPiecesTestCase;

/**
 * What the privacy policy says of the inventory (inventory#50), against what the module does.
 */
final class PrivacyPolicyPiecesTest extends PrivacyPolicyPiecesTestCase
{
    use CreatesInventoryClosings;
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    public function test_the_policy_is_written_with_the_text_of_the_module(): void
    {
        $policy = $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble();

        $this->assertContains('inventory', $policy->ownTextModules);
        $this->assertNotContains('inventory', $policy->reserveModules);
        $this->assertNotContains('inventory', array_map(static fn ($gap): string => $gap->module, $policy->gaps));

        foreach (['el inventario y sus cierres'] as $said) {
            $this->assertStringContainsString($said, $policy->html);
        }
    }

    /**
     * «Quién creó o cambió»: goods, movements and closings are all the module knows of a person. Anything
     * else in the copy needs its words in the policy
     */
    public function test_the_policy_names_everything_the_copy_holds(): void
    {
        $this->assertSame(['el inventario y sus cierres'], array_map(static fn ($item): string => $item->text, $this->policyPieces()->listItems));

        $account = (string) UserModel::factory()->create()->id;
        $item = $this->anItem(['created_by' => $account]);
        $this->aMovement($item, 'retired', '2026-03-01', ['actor_id' => $account, 'quantity_delta' => -1]);
        $this->anApprovedClosing('2025-12-31', ['closed_by' => $account, 'approved_by' => $account]);

        $data = $this->app->make(ActionsPersonalDataSource::class)->exportFor(PersonalDataSubject::forAccount($account))->data;

        $this->assertSame(['items_registered', 'movements', 'closings'], array_keys($data));
        $this->assertNotContains([], $data);
    }
}

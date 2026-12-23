<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Inventory\Domain\Enums\MovementType;
use Modules\Inventory\Infrastructure\PersonalData\ActionsPersonalDataSource;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

/**
 * What an account did in the inventory, handed over through the core's contract (inventory#32).
 */
final class ActionsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use CreatesInventoryClosings;
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(ActionsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        $account = (string) $subject->userId();
        $item = $this->anItem(['created_by' => $account]);
        $this->aMovement($item, 'retired', '2026-03-01', ['actor_id' => $account, 'quantity_delta' => -1]);
        // One closing may be open at a time, so each one seeded is an approved one
        $this->anApprovedClosing((2000 + DB::table('inventory_closings')->count()).'-12-31', ['closed_by' => $account, 'approved_by' => $account]);
    }

    protected function personalDataTables(): array
    {
        return ['inventory_items', 'inventory_movements', 'inventory_closings'];
    }

    /**
     * As the history of the good names them: the person never reads the stored value nor a key (inventory#42).
     *
     * @param  list<string>  $names  in the order of the cases
     */
    #[TestWith(['es', ['Alta', 'Baja', 'Traslado', 'Cambio de estado', 'Corrección', 'Importación', 'Ajuste de recuento']])]
    #[TestWith(['en', ['Added', 'Retired', 'Moved', 'Condition changed', 'Corrected', 'Imported', 'Count adjusted']])]
    public function test_every_kind_of_movement_has_its_name(string $locale, array $names): void
    {
        app()->setLocale($locale);
        $user = UserModel::factory()->create();
        // Added by somebody else, so adding or importing it is told as a movement too
        $item = $this->anItem();
        foreach (MovementType::cases() as $index => $type) {
            $this->aMovement($item, $type->value, '2026-02-0'.($index + 1), ['actor_id' => $user->id]);
        }

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount((string) $user->id));

        $this->assertSame($names, array_column($export->records, 'title'));
        $this->assertSame(array_column(MovementType::cases(), 'value'), array_column($export->data['movements'], 'type'), 'The JSON keeps the stored value.');
    }

    public function test_the_copy_lists_what_the_account_did_and_nothing_written_about_others(): void
    {
        config(['app.display_timezone' => 'Europe/Madrid']);
        Carbon::setTestNow(Carbon::parse('2026-01-15 23:30:00', 'UTC'));
        $user = UserModel::factory()->create();
        $other = UserModel::factory()->create();
        $item = $this->anItem(['name' => 'Proyector', 'created_by' => $user->id, 'notes' => 'Lo trajo Zacarías']);
        $this->aMovement($item, 'acquired', '2026-01-16', ['actor_id' => $user->id, 'quantity_delta' => 4]);
        $this->aMovement($item, 'retired', '2026-02-02', ['actor_id' => $user->id, 'quantity_delta' => -1, 'note' => 'Se lo dejó a Zacarías']);
        $this->aMovement($item, 'relocated', '2026-02-03', ['actor_id' => $other->id, 'to_location_name' => 'Casa de Zacarías']);
        $this->aMovement($item, 'corrected', '2026-02-04', ['actor_id' => $user->id, 'changes' => ['notes' => ['from' => 'Zacarías', 'to' => null]]]);
        $this->anApprovedClosing('2025-12-31', ['closed_by' => $user->id, 'approved_by' => $other->id]);

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount((string) $user->id));

        $this->assertSame(['Proyector'], array_column($export->data['items_registered'], 'item_name'));
        $this->assertSame(['acquired', 'retired', 'corrected'], array_column($export->data['movements'], 'type'));
        $this->assertSame([['label' => 'Ejercicio 2025', 'closed_on' => '2025-12-31', 'action' => 'closed']], $export->data['closings']);
        $this->assertStringNotContainsString('Zacar', json_encode($export->data, JSON_UNESCAPED_UNICODE).json_encode($export->records, JSON_UNESCAPED_UNICODE));

        $text = static fn (string $key): string => __('inventory::personal_data.actions.'.$key);
        // The addition is told once, though it also opened the item's history
        $this->assertSame([
            $text('item_registered'),
            'Baja',
            'Corrección',
            $text('closing_made'),
        ], array_column($export->records, 'title'));
        $this->assertSame([$text('fields.item') => 'Proyector', $text('fields.date') => '16/01/2026'], $export->records[0]->fields);
    }

    public function test_an_approval_is_told_apart_from_the_closing(): void
    {
        $user = UserModel::factory()->create();
        $this->anApprovedClosing('2025-12-31', ['approved_by' => $user->id, 'approved_on' => '2026-02-20']);

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount((string) $user->id));

        $this->assertSame(
            [['label' => 'Ejercicio 2025', 'closed_on' => '2025-12-31', 'action' => 'approved', 'approved_on' => '2026-02-20']],
            $export->data['closings'],
        );
        $this->assertSame(__('inventory::personal_data.actions.closing_approved'), $export->records[0]->title);
    }

    public function test_anonymizing_keeps_the_history_tied_to_the_anonymized_account(): void
    {
        $user = UserModel::factory()->create();
        $item = $this->anItem(['created_by' => $user->id]);
        $this->aMovement($item, 'retired', '2026-03-01', ['actor_id' => $user->id, 'quantity_delta' => -1]);

        $erasure = $this->personalDataSource()->eraseFor(PersonalDataSubject::forAccount((string) $user->id));
        $this->app->make(UserServiceInterface::class)->anonymize((string) $user->id);

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $erasure->outcome);
        $this->assertSame($user->id, DB::table('inventory_items')->value('created_by'));
        $this->assertSame($user->id, DB::table('inventory_movements')->value('actor_id'));
    }

    public function test_an_account_that_did_nothing_is_answered_as_erased(): void
    {
        $subject = PersonalDataSubject::forAccount((string) UserModel::factory()->create()->id);

        $this->assertTrue($this->personalDataSource()->exportFor($subject)->isEmpty());
        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->personalDataSource()->eraseFor($subject)->outcome);
    }

    /**
     * A table or column the module gains has to be given to a source here, or said to hold nothing
     * about anybody.
     */
    public function test_every_table_and_column_of_the_module_is_accounted_for(): void
    {
        $accounted = [
            // inventory.actions: created_by, actor_id, closed_by and approved_by
            'inventory_items' => [
                'id', 'name', 'description', 'barcode', 'category_id', 'location_id', 'quantity', 'initial_quantity',
                'condition', 'acquisition_type', 'acquired_on', 'unit_value', 'voucher_reference', 'book_value',
                'encumbrances', 'notes', 'image_public_id', 'created_by', 'created_at', 'updated_at',
            ],
            'inventory_movements' => [
                'id', 'item_id', 'type', 'quantity_delta', 'retirement_reason', 'from_location_id', 'to_location_id',
                'from_location_name', 'to_location_name', 'changes', 'occurred_on', 'note', 'actor_id', 'created_at',
            ],
            'inventory_closings' => [
                'id', 'label', 'closed_on', 'status', 'unapproved', 'approved_on', 'approval_reference', 'closed_by',
                'approved_by', 'items_count', 'units_count', 'total_value_cents', 'unvalued_count', 'created_at', 'updated_at',
            ],
            // Goods, places and categories: no account, and no field meant for a person
            'inventory_closing_items' => [
                'id', 'closing_id', 'item_id', 'name', 'description', 'category_name', 'location_name', 'quantity',
                'condition', 'acquisition_type', 'acquired_on', 'unit_value', 'total_value_cents', 'voucher_reference',
                'book_value', 'encumbrances',
            ],
            'inventory_categories' => ['id', 'name', 'sort', 'created_at', 'updated_at'],
            'inventory_locations' => ['id', 'name', 'description', 'sort', 'created_at', 'updated_at'],
            'inventory_locks' => ['name'],
        ];

        $tables = array_values(array_filter(
            array_column(Schema::getTables(), 'name'),
            static fn (string $table): bool => str_starts_with($table, 'inventory_'),
        ));

        $this->assertEqualsCanonicalizing(array_keys($accounted), $tables, 'A new table needs a source or a reason why it holds nothing about a person.');

        foreach ($accounted as $table => $columns) {
            $this->assertEqualsCanonicalizing($columns, Schema::getColumnListing($table), "A new column of {$table} needs a source or a reason why it holds nothing about a person.");
        }
    }
}

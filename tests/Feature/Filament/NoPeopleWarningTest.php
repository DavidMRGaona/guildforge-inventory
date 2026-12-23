<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\BasePage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\File;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Filament\Actions\ImportItemsAction;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\CreateInventoryCategory;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ListInventoryClosings;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\CreateInventoryLocation;
use Modules\Inventory\Filament\Support\ClosingActions;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The free texts of the inventory are about goods: nothing looks for people in them, so every
 * field where one could be named says not to (inventory#32).
 *
 * A new text field fails here until it is counted below and, unless it is a number or a code,
 * warned.
 */
final class NoPeopleWarningTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryClosings;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    /** Numbers and codes: nothing to write a person in */
    private const array NOT_FREE_TEXT = ['initial_quantity', 'unit_value', 'book_value', 'barcode', 'units', 'quantity'];

    /** How many text fields each file builds: the forms below are where they are all checked */
    private const array TEXT_FIELDS_PER_FILE = [
        'Filament/Resources/InventoryItemResource.php' => 8,
        'Filament/Resources/InventoryLocationResource.php' => 1,
        'Filament/Support/CatalogueFields.php' => 1,
        'Filament/Support/ClosingActions.php' => 2,
        'Filament/Support/ItemMovementActions.php' => 5,
    ];

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([
            InventoryItemResource::class, InventoryLocationResource::class,
            InventoryCategoryResource::class, InventoryClosingResource::class,
        ]);
        $this->travelTo('2026-06-15 10:00:00');
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE, InventoryPermissions::CLOSE));
    }

    public function test_every_free_text_of_the_create_forms_says_it(): void
    {
        $this->assertWarned(['name', 'description'], $this->schema(Livewire::test(CreateInventoryLocation::class), 'form'));
        $this->assertWarned(['name'], $this->schema(Livewire::test(CreateInventoryCategory::class), 'form'));
        $this->assertWarned(
            ['name', 'description', 'voucher_reference', 'encumbrances', 'notes'],
            $this->schema(Livewire::test(CreateInventoryItem::class), 'form'),
        );
    }

    #[DataProvider('movements')]
    public function test_the_note_of_a_movement_says_it(string $action): void
    {
        $this->aLocation();
        $this->aLocation('Almacén', 2);
        $item = $this->anItem();

        $page = Livewire::test(ListInventoryItems::class)->mountAction(TestAction::make($action)->table($item));

        $this->assertWarned(['note'], $this->schema($page));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function movements(): array
    {
        return ['retiring' => ['retire'], 'relocating' => ['relocate'], 'adjusting the count' => ['adjustCount']];
    }

    public function test_the_label_of_a_closing_says_it(): void
    {
        $page = Livewire::test(ListInventoryClosings::class)->mountAction(ClosingActions::CLOSE);

        $this->assertWarned(['label'], $this->schema($page));
    }

    public function test_the_minutes_of_an_approval_say_it(): void
    {
        $closing = $this->aClosing();

        $page = Livewire::test(ListInventoryClosings::class)->mountAction(TestAction::make(ClosingActions::APPROVE)->table($closing));

        $this->assertWarned(['approval_reference'], $this->schema($page));
    }

    public function test_the_import_dialog_says_it(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->mountAction(ImportItemsAction::NAME)
            ->assertMountedActionModalSee(__('inventory::messages.no_people'));
    }

    public function test_no_text_field_is_left_out_of_these_checks(): void
    {
        $source = dirname(__DIR__, 3).'/src/';
        $found = [];

        foreach (File::allFiles($source) as $file) {
            $count = preg_match_all('/\b(TextInput|Textarea|TagsInput|RichEditor|MarkdownEditor|KeyValue)::make\(/', $file->getContents());

            if ($count > 0) {
                $found[str_replace('\\', '/', $file->getRelativePathname())] = $count;
            }
        }

        ksort($found);
        $this->assertSame(self::TEXT_FIELDS_PER_FILE, $found, 'A new text field has to be warned and checked here.');
    }

    /**
     * The named schema of a page, or the one of the dialog it has open
     *
     * @param  Testable<Component>  $page
     */
    private function schema(Testable $page, ?string $name = null): ?Schema
    {
        $instance = $page->instance();
        $this->assertInstanceOf(BasePage::class, $instance);

        return $instance->getSchema($name ?? (string) $instance->getMountedActionSchemaName());
    }

    /**
     * @param  list<string>  $expected  the free texts the form has
     */
    private function assertWarned(array $expected, ?Schema $schema): void
    {
        $this->assertNotNull($schema);
        $warned = [];

        foreach ($schema->getFlatFields(withHidden: true) as $field) {
            if (! $field instanceof TextInput && ! $field instanceof Textarea) {
                continue;
            }

            if (! in_array($field->getName(), self::NOT_FREE_TEXT, true)) {
                $warned[$field->getName()] = $this->saysIt($field);
            }
        }

        $this->assertEqualsCanonicalizing($expected, array_keys($warned));
        $this->assertSame([], array_keys(array_filter($warned, static fn (bool $says): bool => ! $says)), 'Free texts without the warning.');
    }

    /** Under the field, or at the top of the section that holds it */
    private function saysIt(Field $field): bool
    {
        $text = (string) $field->getChildSchema(Field::BELOW_CONTENT_SCHEMA_KEY)?->toHtmlString();
        $container = $field->getContainer();

        while (($parent = $container->getParentComponent()) instanceof \Filament\Schemas\Components\Component) {
            if ($parent instanceof Section) {
                $description = $parent->getDescription();
                $text .= ' '.($description instanceof Htmlable ? $description->toHtml() : $description);
            }

            $container = $parent->getContainer();
        }

        $text = html_entity_decode($text, ENT_QUOTES);

        return array_any(['no_people', 'no_people_item', 'no_people_label', 'no_people_reference'], fn ($key) => str_contains($text, __('inventory::messages.'.$key)));
    }
}

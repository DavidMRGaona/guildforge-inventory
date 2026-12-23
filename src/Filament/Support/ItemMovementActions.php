<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use App\Application\Services\TimezoneServiceInterface;
use App\Filament\Impersonation\ReadOnlyActions;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\CountAdjustmentDTO;
use Modules\Inventory\Application\DTOs\RelocationDTO;
use Modules\Inventory\Application\DTOs\RetirementDTO;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Application\Services\MovementDateRule;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Enums\RetirementReason;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\ItemNotFoundException;
use Modules\Inventory\Domain\Exceptions\ItemValueTooHighException;
use Modules\Inventory\Domain\Exceptions\MovementDateRefusedException;
use Modules\Inventory\Domain\Exceptions\MovementRefusedException;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;

/**
 * What can be done to an item besides editing it, in the list's ⋯ menu and in the edit page's
 * header: «Dar de baja», «Trasladar» and «Ajustar recuento» with `inventory.manage` (the policy's
 * update) and only while some unit is in force, and «Ver historial» for whoever sees the
 * inventory. The fields refuse what the service would; the service checks it all again under the
 * item's lock, and a refusal that slips past the fields is shown on a notice (or on its field, for
 * a count worth more than an amount holds), never as an error page.
 */
final class ItemMovementActions
{
    public const string RETIRE = 'retire';

    public const string RELOCATE = 'relocate';

    public const string ADJUST_COUNT = 'adjustCount';

    public const string HISTORY = 'history';

    public static function retire(): Action
    {
        return self::changing(self::RETIRE, 'heroicon-o-archive-box-x-mark', 'danger')
            ->modalDescription(self::text('retire.description'))
            ->schema(static fn (InventoryItemModel $record): array => [
                TextInput::make('units')
                    ->label(self::text('fields.units'))
                    ->helperText(self::text('helpers.units', ['quantity' => $record->quantity]))
                    ->integer()
                    ->required()
                    ->default($record->quantity)
                    ->minValue(1)
                    ->maxValue($record->quantity)
                    ->live(onBlur: true),

                Select::make('reason')
                    ->label(self::text('fields.reason'))
                    ->options(ItemTexts::retirementReasons())
                    ->required()
                    ->native(false)
                    ->live(),

                self::dateField(),

                Textarea::make('note')
                    ->label(self::text('fields.note'))
                    ->helperText(self::text('helpers.retire_note').' '.__('inventory::messages.no_people'))
                    ->maxLength(Movement::NOTE_MAX_LENGTH)
                    ->required(static fn (Get $get): bool => $get('reason') === RetirementReason::Other->value)
                    ->rows(3),

                // Retiring every unit leaves the item only for its history: one more step
                Checkbox::make('confirmation')
                    ->label(self::text('retire.confirmation'))
                    ->accepted()
                    ->required()
                    ->visible(static fn (Get $get): bool => self::integer($get('units')) === $record->quantity),
            ])
            ->action(static function (Action $action, InventoryItemModel $record, array $data): void {
                self::run($action, $record, self::RETIRE, static fn (?string $actor): InventoryItem => app(ItemServiceInterface::class)->retire(
                    $record->id,
                    new RetirementDTO(
                        self::integer($data['units'] ?? null),
                        self::string($data['reason'] ?? null),
                        self::day($data['occurred_on'] ?? null),
                        self::note($data),
                        // Only sent while the box shows; the service refuses every unit left without it
                        everyUnitConfirmed: ($data['confirmation'] ?? false) === true,
                    ),
                    $actor,
                ));
            });
    }

    public static function relocate(): Action
    {
        return self::changing(self::RELOCATE, 'heroicon-o-arrows-right-left', 'gray')
            ->modalDescription(self::text('relocate.description'))
            ->schema(static fn (InventoryItemModel $record): array => [
                // Every location but the one it is in; Filament refuses any value not offered
                Select::make('location_id')
                    ->label(self::text('fields.location'))
                    ->helperText(self::text('helpers.location', ['location' => (string) $record->location?->name]))
                    ->options(static fn (): array => self::locationsBut($record->location_id))
                    ->required()
                    ->native(false),

                self::dateField(),

                Textarea::make('note')
                    ->label(self::text('fields.note'))
                    ->helperText(__('inventory::messages.no_people'))
                    ->maxLength(Movement::NOTE_MAX_LENGTH)
                    ->rows(3),
            ])
            ->action(static function (Action $action, InventoryItemModel $record, array $data): void {
                self::run($action, $record, self::RELOCATE, static fn (?string $actor): InventoryItem => app(ItemServiceInterface::class)->relocate(
                    $record->id,
                    new RelocationDTO(self::string($data['location_id'] ?? null), self::day($data['occurred_on'] ?? null), self::note($data)),
                    $actor,
                ));
            });
    }

    public static function adjustCount(): Action
    {
        return self::changing(self::ADJUST_COUNT, 'heroicon-o-calculator', 'gray')
            ->modalDescription(self::text('adjust_count.description'))
            ->schema(static fn (InventoryItemModel $record): array => [
                TextInput::make('quantity')
                    ->label(self::text('fields.quantity'))
                    ->helperText(self::text('helpers.quantity', ['quantity' => $record->quantity, 'initial' => $record->initial_quantity]))
                    ->integer()
                    ->required()
                    ->default($record->quantity)
                    ->minValue(1)
                    ->maxValue(InventoryItemResource::MAX_UNITS)
                    ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if (is_numeric($value) && (int) $value === $record->quantity) {
                            $fail(self::text('refusals.count_unchanged'));
                        }
                    })
                    // Never worth more than an amount holds; checked again under the lock
                    ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $units = filter_var($value, FILTER_VALIDATE_INT);
                        // One written around the module that cannot be read is the service's to refuse
                        $unitValue = $record->unit_value !== null && Money::isDecimal($record->unit_value) ? Money::fromDecimal($record->unit_value) : null;

                        if (is_int($units) && $unitValue instanceof Money && $units > 0 && ! $unitValue->fitsTimes($units)) {
                            $fail(ItemTexts::quantityTooHigh($unitValue));
                        }
                    }),

                self::dateField(),

                Textarea::make('note')
                    ->label(self::text('fields.note'))
                    ->helperText(self::text('helpers.adjust_note').' '.__('inventory::messages.no_people'))
                    ->maxLength(Movement::NOTE_MAX_LENGTH)
                    ->required()
                    ->rows(3),
            ])
            ->action(static function (Action $action, InventoryItemModel $record, array $data): void {
                self::run($action, $record, self::ADJUST_COUNT, static fn (?string $actor): InventoryItem => app(ItemServiceInterface::class)->adjustCount(
                    $record->id,
                    new CountAdjustmentDTO(self::integer($data['quantity'] ?? null), self::day($data['occurred_on'] ?? null), self::note($data)),
                    $actor,
                ));
            });
    }

    /**
     * Only reads, so it also runs while an administrator impersonates in «Solo mirar»
     */
    public static function history(): Action
    {
        return ReadOnlyActions::allow(Action::make(self::HISTORY)
            ->label(self::text('history.label'))
            ->icon('heroicon-o-clock')
            ->color('gray')
            ->authorize('view')
            ->slideOver()
            ->modalHeading(static fn (InventoryItemModel $record): string => self::text('history.heading', ['name' => $record->name]))
            ->modalContent(static function (InventoryItemModel $record): View {
                /** @var view-string $view */
                $view = 'inventory::filament.item-history';

                return view($view, ['entries' => ItemHistory::entries($record)]);
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(self::text('history.close')));
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function text(string $key, array $replace = []): string
    {
        return (string) __('inventory::messages.items.movements.'.$key, $replace);
    }

    /**
     * What the three actions that change an item share: who may run them and when
     */
    private static function changing(string $name, string $icon, string $color): Action
    {
        $key = $name === self::ADJUST_COUNT ? 'adjust_count' : $name;

        return Action::make($name)
            ->label(self::text($key.'.label'))
            ->icon($icon)
            ->color($color)
            ->authorize('update')
            // An item with every unit retired is kept only for its history
            ->visible(static fn (InventoryItemModel $record): bool => $record->quantity > 0)
            ->modalHeading(static fn (InventoryItemModel $record): string => self::text($key.'.heading', ['name' => $record->name]))
            ->modalSubmitActionLabel(self::text($key.'.submit'));
    }

    /**
     * The day it happened: today by default, never after today nor on or before the last approved
     * closing, as MovementDateRule allows it
     */
    private static function dateField(): DatePicker
    {
        return DatePicker::make('occurred_on')
            ->label(self::text('fields.occurred_on'))
            ->helperText(self::text('helpers.occurred_on'))
            ->native(false)
            ->displayFormat('d/m/Y')
            ->required()
            ->default(static fn (): string => app(TimezoneServiceInterface::class)->today()->format('Y-m-d'))
            ->maxDate(static fn (): string => app(TimezoneServiceInterface::class)->today()->format('Y-m-d'))
            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', self::day($value));

                if (! $date instanceof DateTimeImmutable) {
                    return;
                }

                $refusal = app(MovementDateRule::class)->refusal($date);

                if ($refusal !== null) {
                    $fail(ItemTexts::dateRefusal('movements.validation.occurred_on', $refusal));
                }
            });
    }

    /**
     * Runs the service as the signed-in account and tells how it went. A refusal keeps the dialog
     * open with a notice that says why; the record is read again so the page shows the change.
     *
     * @param  Closure(?string): InventoryItem  $change
     */
    private static function run(Action $action, InventoryItemModel $record, string $name, Closure $change): void
    {
        $actor = auth()->id();

        try {
            $change(is_string($actor) ? $actor : null);
        } catch (ItemValueTooHighException $refused) {
            // Only a count adjustment checks the value (retiring and moving never raise it): its
            // unit value changed while the dialog was open, or the item was already past the rule
            throw ValidationException::withMessages([
                'mountedActions.0.data.quantity' => ItemTexts::quantityTooHigh($refused->unitValue),
            ]);
        } catch (MovementRefusedException $refused) {
            self::refuse($action, self::text('refusals.'.$refused->reason->value, ['max' => ItemTexts::count(InventoryItem::MAX_UNITS)]));
        } catch (MovementDateRefusedException $refused) {
            self::refuse($action, ItemTexts::dateRefusal('movements.validation.occurred_on', $refused->reason));
        } catch (ItemNotFoundException|CatalogueEntryNotFoundException|InvalidArgumentException) {
            self::refuse($action, self::text('refusals.not_saved'));
        }

        $record->refresh();

        Notification::make()
            ->success()
            ->title(self::text(($name === self::ADJUST_COUNT ? 'adjust_count' : $name).'.done'))
            ->send();
    }

    private static function refuse(Action $action, string $message): never
    {
        Notification::make()->danger()->title($message)->send();

        $action->halt();

        // halt() always throws; this only tells static analysis so
        throw new \LogicException('The action was not halted');
    }

    /**
     * @return array<string, string>
     */
    private static function locationsBut(string $locationId): array
    {
        /** @var array<string, string> */
        return InventoryLocationModel::query()
            ->whereKeyNot($locationId)
            ->orderBy('sort')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private static function day(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_string($value) ? substr($value, 0, 10) : '';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function note(array $data): ?string
    {
        $note = $data['note'] ?? null;

        return is_string($note) ? $note : null;
    }

    private static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}

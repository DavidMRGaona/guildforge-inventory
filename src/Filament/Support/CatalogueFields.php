<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use Closure;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryInUseException;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;

/**
 * What the categories and the locations share in the panel: the name field, the last change
 * column and the deletion, refused while any item uses the entry.
 */
final class CatalogueFields
{
    /**
     * The name, stored trimmed and refused when another entry has it in other capitals
     *
     * @param  Closure(string, ?string): bool  $isTaken  the service's check: name, id of the record edited
     */
    public static function name(Closure $isTaken): TextInput
    {
        return TextInput::make('name')
            ->label(self::text('fields.name'))
            ->required()
            ->maxLength(CatalogueName::MAX_LENGTH)
            ->dehydrateStateUsing(static fn (mixed $state): string => CatalogueName::normalise(is_string($state) ? $state : ''))
            ->rule(static fn (?Model $record): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($isTaken, $record): void {
                $typed = is_string($value) ? $value : '';

                // As CatalogueName trims it: `required` only trims ASCII spaces, so a name of
                // Unicode spaces alone (U+00A0…) gets here and is blank all the same. The length
                // is left to maxLength()
                if (CatalogueName::normalise($typed) === '') {
                    $fail(self::text('validation.name_blank'));

                    return;
                }

                $id = $record?->getKey();

                if ($isTaken($typed, is_string($id) ? $id : null)) {
                    $fail(self::text('validation.name_taken'));
                }
            });
    }

    public static function updatedAt(): TextColumn
    {
        return TextColumn::make('updated_at')
            ->label(self::text('fields.updated_at'))
            ->dateTime('d/m/Y H:i')
            ->sortable()
            ->visibleFrom('md');
    }

    /**
     * Deleting cannot be undone: a dialog with a box to tick, and the service does it. Hidden
     * while any item uses the entry; the service checks again, so an item added meanwhile only
     * gets the refusal notice, never an error
     *
     * @param  Closure(string): void  $delete  the service's deletion, given the record's id
     * @param  Closure(string): bool  $isInUse  the service's check, given the record's id
     */
    public static function deleteAction(DeleteAction $action, string $description, Closure $delete, Closure $isInUse): DeleteAction
    {
        return ConfirmedDeletion::configure($action, $description, static function (string $id) use ($delete): bool {
            try {
                $delete($id);
            } catch (CatalogueEntryInUseException) {
                return false;
            }

            return true;
        })
            ->hidden(static fn (Model $record): bool => $isInUse((string) $record->getKey()))
            ->failureNotificationTitle(self::text('delete.in_use'));
    }

    private static function text(string $key): string
    {
        return (string) __('inventory::messages.catalogues.'.$key);
    }
}

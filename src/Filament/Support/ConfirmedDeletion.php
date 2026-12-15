<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use Closure;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Checkbox;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleting cannot be undone: a dialog with a box to tick, and the module's service does it.
 * Shared by items, categories and locations.
 */
final class ConfirmedDeletion
{
    /**
     * @param  Closure(string): bool  $delete  the service's deletion, given the record's id; false
     *                                         when the service refused it (the failure notice says why)
     */
    public static function configure(DeleteAction $action, string $description, Closure $delete): DeleteAction
    {
        return $action
            ->modalDescription($description)
            ->schema([
                Checkbox::make('confirmation')
                    ->label((string) __('inventory::messages.catalogues.delete.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->using(static fn (Model $record): bool => $delete((string) $record->getKey()));
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryItemResource\Pages;

use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Inventory\Domain\Exceptions\AcquisitionDateRefusedException;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\ItemValueTooHighException;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Support\ItemTexts;

/**
 * What the create and edit pages share: the service's refusals shown on the form, never as an
 * error page. The fields' rules refuse the same first; these catch what slips past them (a
 * category deleted meanwhile, a day that turned while the form was open, units adjusted while
 * the unit value was being edited).
 */
trait SavesThroughItemService
{
    /**
     * @template T
     *
     * @param  Closure(): T  $save
     * @return T
     */
    private function saveThroughService(Closure $save): mixed
    {
        try {
            return $save();
        } catch (AcquisitionDateRefusedException $refused) {
            throw ValidationException::withMessages([
                'data.acquired_on' => ItemTexts::dateRefusal('validation.acquired_on', $refused->reason),
            ]);
        } catch (ItemValueTooHighException $refused) {
            throw ValidationException::withMessages([
                'data.unit_value' => ItemTexts::unitValueTooHigh($refused->quantity),
            ]);
        } catch (CatalogueEntryNotFoundException|InvalidArgumentException) {
            Notification::make()
                ->danger()
                ->title(InventoryItemResource::text('validation.not_saved'))
                ->send();

            throw new Halt;
        }
    }
}

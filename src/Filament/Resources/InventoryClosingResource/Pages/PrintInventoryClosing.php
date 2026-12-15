<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages;

use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Support\ClosingPrintSheet;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

/**
 * A closing on paper, for the general assembly: a page of the panel drawn on its own sheet, without
 * the panel around it, that the browser prints or saves as PDF. Only with `inventory.view_any`
 * (InventoryClosingPolicy::export()); it only reads, so it opens while an administrator only looks.
 */
final class PrintInventoryClosing extends Page
{
    use InteractsWithRecord;

    protected static string $resource = InventoryClosingResource::class;

    protected string $view = 'inventory::filament.closing-print';

    public function mount(int|string $record): void
    {
        // Whoever may not print learns nothing, not even whether the closing exists
        abort_unless(Gate::allows('export', InventoryClosingModel::class), 403);
        abort_unless(is_string($record) && Str::isUuid($record), 404);

        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return $this->closing()->label;
    }

    public function render(): View
    {
        /** @var view-string $view */
        $view = $this->view;

        return view($view, [
            ...ClosingPrintSheet::of($this->closing()),
            'backUrl' => InventoryClosingResource::getUrl('view', ['record' => $this->closing()]),
        ])->layout('inventory::filament.print-layout', [
            'title' => __('inventory::messages.closings.print.title', ['label' => $this->closing()->label]),
        ]);
    }

    private function closing(): InventoryClosingModel
    {
        $record = $this->getRecord();

        if (! $record instanceof InventoryClosingModel) {
            abort(404);
        }

        return $record;
    }
}

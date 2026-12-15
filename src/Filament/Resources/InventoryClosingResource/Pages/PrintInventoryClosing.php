<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Support\ClosingPrintSheet;
use Modules\Inventory\Filament\Support\ClosingTexts;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;

/**
 * A closing on paper, for the general assembly: a page of the panel drawn on its own sheet, without
 * the panel around it, that the browser prints or saves as PDF. Only with `inventory.view_any`
 * (InventoryClosingPolicy::export()); it only reads, so it opens while an administrator only looks,
 * and then says so on screen.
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
            'impersonation' => $this->impersonationNotice(),
        ])->layout('inventory::filament.print-layout', [
            'title' => __('inventory::messages.closings.print.title', ['label' => $this->closing()->label]),
        ]);
    }

    /**
     * The sheet has no panel around it, so it says on screen (never on paper) that an
     * administrator is impersonating, as the panel's band would; null otherwise
     */
    private function impersonationNotice(): ?string
    {
        $impersonation = app(ImpersonationContextInterface::class);
        $mode = $impersonation->mode();

        if (! $impersonation->isActive() || ! $mode instanceof ImpersonationMode) {
            return null;
        }

        $target = $impersonation->target();

        return (string) __('inventory::messages.closings.print.impersonating', [
            'name' => ClosingTexts::person($target instanceof UserModel ? $target : null),
            'mode' => __('inventory::messages.closings.print.impersonation_modes.'.$mode->value),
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

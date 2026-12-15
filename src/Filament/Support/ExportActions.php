<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use App\Application\Services\TimezoneServiceInterface;
use App\Filament\Impersonation\ReadOnlyActions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Infrastructure\Export\CsvInventoryExport;
use Modules\Inventory\Infrastructure\Export\ExportTable;
use Modules\Inventory\Infrastructure\Export\InventoryExportTables;
use Modules\Inventory\Infrastructure\Export\XlsxInventoryExport;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use OpenSpout\Common\Exception\OpenSpoutException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Exportar» the inventory (what its list shows now, with its filters and search) and a closing
 * (its copy), as `.xlsx` or `.csv`, and «Imprimir» a closing. All only read, so they are marked
 * for a read-only impersonation, and all need `inventory.view_any` (the policies' `export`).
 */
final class ExportActions
{
    public const string XLSX = 'exportXlsx';

    public const string CSV = 'exportCsv';

    public const string PRINT = 'print';

    private const string XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const string CSV_TYPE = 'text/csv; charset=UTF-8';

    /**
     * The inventory list's «Exportar» menu
     */
    public static function inventory(): ActionGroup
    {
        return self::menu([self::inventoryAction(self::XLSX), self::inventoryAction(self::CSV)]);
    }

    /**
     * A closing page's «Exportar» menu
     */
    public static function closingMenu(): ActionGroup
    {
        return self::menu(self::closing());
    }

    /**
     * Both formats for a closing: in its page's menu and in the ⋯ menu of the list
     *
     * @return list<Action>
     */
    public static function closing(): array
    {
        return [self::closingAction(self::XLSX), self::closingAction(self::CSV)];
    }

    /**
     * Opens the printable view of a closing in a new tab
     */
    public static function print(): Action
    {
        return ReadOnlyActions::allow(Action::make(self::PRINT)
            ->label(self::text('actions.print'))
            ->icon('heroicon-o-printer')
            ->color('gray')
            ->authorize('export')
            ->url(static fn (InventoryClosingModel $record): string => InventoryClosingResource::getUrl('print', ['record' => $record]))
            ->openUrlInNewTab());
    }

    /**
     * @param  list<Action>  $actions
     */
    private static function menu(array $actions): ActionGroup
    {
        return ActionGroup::make($actions)
            ->label(self::text('actions.group'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->button();
    }

    private static function inventoryAction(string $name): Action
    {
        return self::format(Action::make($name), $name)
            ->authorize(static fn (): bool => Gate::allows('export', InventoryItemModel::class))
            ->action(static function (HasTable $livewire) use ($name): ?StreamedResponse {
                // The list's own query: its filters, search and order
                $query = $livewire->getFilteredSortedTableQuery();

                if (! $query instanceof Builder) {
                    return null;
                }

                /** @var Builder<InventoryItemModel> $query */
                return self::download(
                    app(InventoryExportTables::class)->current($query, app(TimezoneServiceInterface::class)->today()),
                    $name,
                );
            });
    }

    private static function closingAction(string $name): Action
    {
        return self::format(Action::make($name), $name)
            ->authorize('export')
            ->action(static fn (InventoryClosingModel $record): ?StreamedResponse => self::download(
                app(InventoryExportTables::class)->closing($record),
                $name,
            ));
    }

    private static function format(Action $action, string $name): Action
    {
        $format = $name === self::CSV ? 'csv' : 'xlsx';

        return ReadOnlyActions::allow($action
            ->label(self::text('actions.'.$format))
            ->icon($format === 'csv' ? 'heroicon-o-document-text' : 'heroicon-o-table-cells'));
    }

    /**
     * The file is written whole before it is sent, so a failure shows a notice rather than half
     * a file
     */
    private static function download(ExportTable $table, string $name): ?StreamedResponse
    {
        try {
            [$bytes, $extension, $type] = $name === self::CSV
                ? [app(CsvInventoryExport::class)->bytes($table), 'csv', self::CSV_TYPE]
                : [app(XlsxInventoryExport::class)->bytes($table), 'xlsx', self::XLSX_TYPE];
        } catch (RuntimeException|OpenSpoutException) {
            Notification::make()->danger()->title(self::text('failed'))->send();

            return null;
        }

        return response()->streamDownload(
            static function () use ($bytes): void {
                echo $bytes;
            },
            $table->fileName.'.'.$extension,
            ['Content-Type' => $type],
        );
    }

    private static function text(string $key): string
    {
        return (string) __('inventory::messages.export.'.$key);
    }
}

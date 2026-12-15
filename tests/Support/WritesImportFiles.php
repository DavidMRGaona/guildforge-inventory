<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use App\Application\Spreadsheets\DTOs\SpreadsheetDTO;
use Modules\Inventory\Infrastructure\Services\Import\ItemImportSpreadsheet;

/**
 * Files to import, written to temporary paths as the panel's upload would leave them, with the
 * template's columns and a valid row that each test changes where it needs to.
 */
trait WritesImportFiles
{
    /** @var list<string> */
    private array $importFiles = [];

    /**
     * The columns of the template, in its order
     *
     * @return list<string>
     */
    protected function importHeaders(): array
    {
        return [
            'Nombre', 'Descripción', 'Categoría', 'Ubicación', 'Cantidad', 'Estado', 'Forma de adquisición',
            'Fecha de adquisición', 'Valor por unidad', 'Justificante', 'Valor contable', 'Cargas', 'Notas',
            'Código de barras',
        ];
    }

    /**
     * A valid row, every optional cell empty, with the cells given replaced by their header
     *
     * @param  array<string, string>  $cells
     * @return array<string, string>
     */
    protected function importRow(array $cells = []): array
    {
        return [
            'Nombre' => 'Sillas plegables',
            'Descripción' => '',
            'Categoría' => 'Mobiliario',
            'Ubicación' => 'Local',
            'Cantidad' => '10',
            'Estado' => 'Bueno',
            'Forma de adquisición' => 'Compra',
            'Fecha de adquisición' => '',
            'Valor por unidad' => '',
            'Justificante' => '',
            'Valor contable' => '',
            'Cargas' => '',
            'Notas' => '',
            'Código de barras' => '',
            ...$cells,
        ];
    }

    /**
     * A CSV separated by «;», as Excel in Spanish saves it
     *
     * @param  list<array<string, string>>  $rows  each by header
     * @param  list<string>|null  $headers  the template's when null
     */
    protected function importCsv(array $rows, ?array $headers = null): string
    {
        $headers ??= $this->importHeaders();
        $lines = [implode(';', $headers)];

        foreach ($rows as $row) {
            $lines[] = implode(';', array_map(static fn (string $header): string => $row[$header] ?? '', $headers));
        }

        return $this->importFile(implode("\n", $lines)."\n");
    }

    protected function importFile(string $bytes): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'inventory-import-');
        file_put_contents($path, $bytes);
        $this->importFiles[] = $path;

        return $path;
    }

    protected function sheet(string $path): SpreadsheetDTO
    {
        return app(ItemImportSpreadsheet::class)->read($path);
    }

    protected function tearDown(): void
    {
        foreach ($this->importFiles as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }
}

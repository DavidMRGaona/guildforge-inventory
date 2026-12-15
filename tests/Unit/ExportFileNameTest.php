<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use DateTimeImmutable;
use Modules\Inventory\Infrastructure\Export\ExportFileName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Downloads are named by the day or by the closing's label, with nothing a file system or a
 * header could stumble on: lower-case letters, digits and hyphens only
 */
final class ExportFileNameTest extends TestCase
{
    public function test_the_current_inventory_is_named_by_the_day(): void
    {
        $this->assertSame('inventario-2026-06-15', ExportFileName::current(new DateTimeImmutable('2026-06-15')));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function labels(): array
    {
        return [
            'plain' => ['Ejercicio 2025', 'inventario-ejercicio-2025'],
            'accents and quotes' => ['«Año» 2025/26: cierre', 'inventario-ano-2025-26-cierre'],
            'path and header tricks' => ["../../etc/passwd\r\nX-Header: 1", 'inventario-etc-passwd-x-header-1'],
            'only symbols' => ['¿?¡!', 'inventario-cierre'],
            'at sign' => ['Cierre @ local', 'inventario-cierre-local'],
        ];
    }

    #[DataProvider('labels')]
    public function test_a_closing_is_named_by_its_label_sanitised(string $label, string $expected): void
    {
        $this->assertSame($expected, ExportFileName::closing($label));
    }

    public function test_a_long_label_is_cut(): void
    {
        $name = ExportFileName::closing(str_repeat('Ejercicio ', 20));

        $this->assertLessThanOrEqual(ExportFileName::MAX_LENGTH, strlen($name));
        $this->assertMatchesRegularExpression('/^inventario-[a-z0-9]+(?:-[a-z0-9]+)*$/', $name);
    }
}

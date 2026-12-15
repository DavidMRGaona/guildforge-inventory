<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Export;

use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * How downloads are named, without extension: the current inventory by the day, a closing by its
 * label. Only lower-case letters, digits and hyphens, so no file system nor header stumbles on it.
 */
final class ExportFileName
{
    public const int MAX_LENGTH = 80;

    private const string PREFIX = 'inventario-';

    /** When a label has nothing left once sanitised */
    private const string FALLBACK = 'cierre';

    public static function current(DateTimeInterface $day): string
    {
        return self::PREFIX.$day->format('Y-m-d');
    }

    public static function closing(string $label): string
    {
        // Whatever is not a letter or a digit separates words (Str::slug() would glue «2025/26»);
        // without the dictionary, «@» is dropped rather than spelt out
        $slug = Str::slug((string) preg_replace('/[^\pL\pN]+/u', ' ', $label), '-', 'en', []);
        $slug = trim(substr($slug, 0, self::MAX_LENGTH - strlen(self::PREFIX)), '-');

        return self::PREFIX.($slug === '' ? self::FALLBACK : $slug);
    }
}

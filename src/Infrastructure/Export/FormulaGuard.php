<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Export;

/**
 * Names, descriptions and references are written by people: a spreadsheet must never run one as
 * a formula (CSV injection). A text starting with `=`, `+`, `-`, `@`, a tab or a carriage return
 * gets a leading single quote, in both formats.
 */
final class FormulaGuard
{
    public static function neutralise(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Unit;

use Modules\Inventory\Infrastructure\Export\FormulaGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A text a spreadsheet could take for a formula gets a leading single quote: names and
 * descriptions are written by people, and an export must never run them
 */
final class FormulaGuardTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function formulas(): array
    {
        return [
            'equals' => ['=HYPERLINK("http://example.test","Clic")'],
            'plus' => ['+34 600 000 000'],
            'minus' => ['-2+3'],
            'at' => ['@SUM(A1:A3)'],
            'tab' => ["\t=1+1"],
            'carriage return' => ["\r=1+1"],
        ];
    }

    #[DataProvider('formulas')]
    public function test_a_text_a_spreadsheet_would_run_is_neutralised(string $text): void
    {
        $this->assertSame("'".$text, FormulaGuard::neutralise($text));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function plainTexts(): array
    {
        return [
            'name' => ['Sillas plegables'],
            'empty' => [''],
            'equals later' => ['Mesa = 2 m'],
            'space first' => [' =1+1'],
            'accents' => ['Árbol de Navidad'],
        ];
    }

    #[DataProvider('plainTexts')]
    public function test_other_texts_are_left_as_they_are(string $text): void
    {
        $this->assertSame($text, FormulaGuard::neutralise($text));
    }
}

<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Stops "formula injection" in the Excel files the platform produces.
 *
 * PhpSpreadsheet turns any text that starts with "=" into a live formula. A study name, an
 * expense name or a customer name typed as  =HYPERLINK("https://evil.example","Click")  would
 * then become a working formula in the file a colleague (or the board) opens.
 *
 * This binder writes such text as plain text instead. Numbers, dates and ordinary text are
 * handled exactly as before, and no export in the platform writes an intentional formula.
 */
class SafeSpreadsheetBinder extends DefaultValueBinder
{
    /** True for text a spreadsheet program would run as a formula or a command. */
    public static function looksLikeFormula(mixed $value): bool
    {
        if (! is_string($value) || $value === '') {
            return false;
        }

        $first = $value[0];

        if ($first === '=' || $first === '@' || $first === "\t" || $first === "\r") {
            return true;
        }

        // "+5" or "-12.5" are numbers typed as text; "-cmd|..." or "+SUM(...)" are not.
        return ($first === '+' || $first === '-') && ! is_numeric($value);
    }

    public function bindValue(Cell $cell, $value = null): bool
    {
        if (self::looksLikeFormula($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}

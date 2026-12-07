<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Services;

/**
 * Builds RFC 4180 CSV text. Text cells that a spreadsheet would read as a
 * formula (starting with = + - @, tab or carriage return) get a leading
 * single quote so they are shown as text instead of being evaluated.
 */
class Csv
{
    const BOM = "\xEF\xBB\xBF";

    public static function cell($value)
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            // Numbers we computed ourselves are safe and must stay numeric.
            return (string) $value;
        }
        $s = (string) $value;
        $first = substr(ltrim($s, " "), 0, 1);
        if ($first !== '' && strpos("=+-@\t\r", $first) !== false) {
            $s = "'" . $s;
        }
        if (preg_match('/[",\r\n]/', $s) || $s !== trim($s)) {
            $s = '"' . str_replace('"', '""', $s) . '"';
        }
        return $s;
    }

    public static function row(array $cells)
    {
        return implode(',', array_map([self::class, 'cell'], array_values($cells))) . "\r\n";
    }

    /** Whole document: a UTF-8 byte order mark (for Excel), the header row, then the rows. */
    public static function build(array $header, array $rows)
    {
        $out = self::BOM . self::row($header);
        foreach ($rows as $r) {
            $out .= self::row($r);
        }
        return $out;
    }
}

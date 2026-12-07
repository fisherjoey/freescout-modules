<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Services;

/**
 * RFC 4180 CSV. A text cell that a spreadsheet would treat as a formula
 * (first character = + - @, tab or carriage return, after leading spaces)
 * gets a single quote in front so it is shown as text.
 */
class Csv
{
    const BOM = "\xEF\xBB\xBF";

    public static function cell($value)
    {
        if ($value === null) {
            return '';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        $s = (string) $value;
        $first = substr(ltrim($s, ' '), 0, 1);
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

    /** UTF-8 byte order mark (so Excel reads accents), header row, data rows. */
    public static function build(array $header, $rows)
    {
        $out = self::BOM . self::row($header);
        foreach ($rows as $r) {
            $out .= self::row($r);
        }
        return $out;
    }

    public static function response($filename, $body)
    {
        return response($body, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}

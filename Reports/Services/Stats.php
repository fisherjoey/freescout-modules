<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Services;

/**
 * Plain statistics over lists of numbers. No database access, so it is easy to test.
 */
class Stats
{
    /**
     * Median. For an even count it is the mean of the two middle values.
     * Returns null for an empty list.
     */
    public static function median(array $values)
    {
        $n = count($values);
        if ($n === 0) {
            return null;
        }
        $v = self::sorted($values);
        $mid = intdiv($n, 2);
        if ($n % 2 === 1) {
            return $v[$mid];
        }
        return ($v[$mid - 1] + $v[$mid]) / 2;
    }

    /**
     * Percentile by the nearest-rank method: the smallest value such that at
     * least $p percent of the values are less than or equal to it.
     * Rank = ceil(p/100 * n), 1-based. Integer arithmetic avoids float rounding.
     * Returns null for an empty list.
     */
    public static function percentile(array $values, $p)
    {
        $n = count($values);
        if ($n === 0) {
            return null;
        }
        $p = max(0, min(100, (int) $p));
        $v = self::sorted($values);
        $rank = intdiv($p * $n + 99, 100);
        $rank = max(1, min($n, $rank));
        return $v[$rank - 1];
    }

    public static function mean(array $values)
    {
        $n = count($values);
        if ($n === 0) {
            return null;
        }
        return array_sum($values) / $n;
    }

    /** Seconds to hours, rounded to two decimals. Null stays null. */
    public static function hours($seconds)
    {
        return $seconds === null ? null : round($seconds / 3600, 2);
    }

    /** Seconds to days, rounded to one decimal. Null stays null. */
    public static function days($seconds)
    {
        return $seconds === null ? null : round($seconds / 86400, 1);
    }

    protected static function sorted(array $values)
    {
        $v = array_values(array_map(function ($x) {
            return $x + 0;
        }, $values));
        sort($v, SORT_NUMERIC);
        return $v;
    }
}

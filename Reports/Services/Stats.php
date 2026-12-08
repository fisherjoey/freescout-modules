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

    /**
     * Time spent in each stage, from stage visits.
     *
     * A visit is one stay of a file in a stage: ['stage_id' => int,
     * 'entered' => unix seconds, 'left' => unix seconds or null while the file
     * is still there]. Moving back to an earlier stage is a new visit, so a
     * file can have several visits to one stage and each one counts.
     *
     * Only finished visits (left set) go into the median and 90th percentile.
     * Visits still open are counted separately with their average age so far,
     * measured up to $nowTs. A visit that ended before it started (clock skew)
     * counts as zero.
     *
     * @return array [stage_id => ['visits' => int, 'median_days' => ?float,
     *   'p90_days' => ?float, 'open' => int, 'open_avg_days' => ?float]]
     */
    public static function stageTimes(array $visits, $nowTs)
    {
        $done = [];
        $open = [];
        foreach ($visits as $v) {
            $sid = (int) $v['stage_id'];
            if ($v['left'] === null) {
                $open[$sid][] = max(0, (int) $nowTs - (int) $v['entered']);
            } else {
                $done[$sid][] = max(0, (int) $v['left'] - (int) $v['entered']);
            }
        }
        $out = [];
        foreach (array_unique(array_merge(array_keys($done), array_keys($open))) as $sid) {
            $d = $done[$sid] ?? [];
            $o = $open[$sid] ?? [];
            $out[$sid] = [
                'visits' => count($d),
                'median_days' => self::days(self::median($d)),
                'p90_days' => self::days(self::percentile($d, 90)),
                'open' => count($o),
                'open_avg_days' => self::days(self::mean($o)),
            ];
        }
        return $out;
    }

    /**
     * The slowest stage: the highest median days. A tie goes to the higher
     * 90th percentile, then to the earlier row. Rows without a median (no
     * finished visits) never win. Null when no row has a median.
     *
     * @param array $rows ordered rows with 'stage_id', 'median_days', 'p90_days'
     */
    public static function slowest(array $rows)
    {
        $best = null;
        foreach ($rows as $r) {
            if ($r['median_days'] === null) {
                continue;
            }
            if ($best === null
                || $r['median_days'] > $best['median_days']
                || ($r['median_days'] == $best['median_days'] && $r['p90_days'] > $best['p90_days'])) {
                $best = $r;
            }
        }
        return $best === null ? null : $best['stage_id'];
    }

    /**
     * Files completed between $fromTs and $toTs (both inclusive), and how long
     * each took.
     *
     * Visits carry 'file_id', 'stage_id', 'entered', 'left' and optionally
     * 'owner' (who owned the file when the visit ended). A file is completed
     * in the period when it entered a final stage inside the period; if it did
     * so more than once, the last such entry counts. Its total time runs from
     * its first visit to any stage (which may be before the period) to that
     * entry. A file that never reached a final stage is not completed.
     *
     * 'by' is the owner of the visit the file left last, at or before it was
     * completed (the person who handed it to the final stage). Null when
     * nobody owned it or there is no such visit.
     *
     * @param int[] $finalStageIds
     * @return array [file_id => ['seconds' => int, 'at' => int, 'by' => ?int]], by file id
     */
    public static function completions(array $visits, array $finalStageIds, $fromTs, $toTs)
    {
        $finals = array_flip(array_map('intval', $finalStageIds));
        $byFile = [];
        foreach ($visits as $v) {
            $byFile[(int) $v['file_id']][] = $v;
        }
        ksort($byFile);
        $out = [];
        foreach ($byFile as $fid => $list) {
            $start = null;
            $done = null;
            foreach ($list as $v) {
                $e = (int) $v['entered'];
                $start = $start === null ? $e : min($start, $e);
                if (isset($finals[(int) $v['stage_id']]) && $e >= $fromTs && $e <= $toTs && ($done === null || $e > $done)) {
                    $done = $e;
                }
            }
            if ($done === null) {
                continue;
            }
            $by = null;
            $lastLeft = null;
            foreach ($list as $v) {
                if (isset($finals[(int) $v['stage_id']]) || $v['left'] === null) {
                    continue;
                }
                $l = (int) $v['left'];
                if ($l <= $done && ($lastLeft === null || $l >= $lastLeft)) {
                    $lastLeft = $l;
                    $by = isset($v['owner']) && $v['owner'] !== null ? (int) $v['owner'] : null;
                }
            }
            $out[$fid] = ['seconds' => max(0, $done - $start), 'at' => $done, 'by' => $by];
        }
        return $out;
    }

    /** Due-date groups, in the order they are shown. */
    const DUE_BUCKETS = ['late', 'week', 'month', 'later', 'none'];

    /**
     * Whole days from $today to $due, both 'Y-m-d'. Negative when $due has
     * passed, 0 when it is today. Null when there is no due date.
     */
    public static function daysLeft($due, $today)
    {
        if ($due === null || $due === '') {
            return null;
        }
        $a = new \DateTimeImmutable(substr((string) $today, 0, 10), new \DateTimeZone('UTC'));
        $b = new \DateTimeImmutable(substr((string) $due, 0, 10), new \DateTimeZone('UTC'));
        return intdiv($b->getTimestamp() - $a->getTimestamp(), 86400);
    }

    /**
     * Which due-date group a file belongs to: 'late' (the due date has
     * passed; a file due today is not late yet), 'week' (due today or in the
     * next 7 days), 'month' (in 8 to 30 days), 'later' (more than 30 days
     * away) or 'none' (no due date).
     */
    public static function dueBucket($due, $today)
    {
        $d = self::daysLeft($due, $today);
        if ($d === null) {
            return 'none';
        }
        if ($d < 0) {
            return 'late';
        }
        if ($d <= 7) {
            return 'week';
        }
        if ($d <= 30) {
            return 'month';
        }
        return 'later';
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

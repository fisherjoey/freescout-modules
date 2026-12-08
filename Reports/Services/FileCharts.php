<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Services;

/**
 * Geometry for the client file charts (inline SVG, no library). Pure layout
 * over rows FileReports already computed: it never changes a number.
 */
class FileCharts
{
    const WIDTH = 960;

    /** Stage chart: room for stage names on the left and the value text on the right. */
    const S_LEFT = 180;
    const S_RIGHT = 250;
    const S_TOP = 8;
    const S_ROW = 40;
    const S_BAR = 16;
    const S_AXIS = 30;

    /** Longest stage name drawn in the chart; the full name is in the title and the table. */
    const NAME_CHARS = 24;

    /**
     * Horizontal bars, one per stage in board order: the median as a bar and
     * the 90th percentile as a thin whisker past it.
     *
     * @param array $rows rows of FileReports::timeInStages()['stages']
     */
    public static function stages(array $rows, $slowestId)
    {
        $max = 0;
        foreach ($rows as $r) {
            $max = max($max, (float) $r['median_days'], (float) $r['p90_days']);
        }
        list($top, $step) = self::scale($max);
        $plotW = self::WIDTH - self::S_LEFT - self::S_RIGHT;
        $x = function ($v) use ($top, $plotW) {
            return round(self::S_LEFT + ($v / $top) * $plotW, 2);
        };
        $height = self::S_TOP + count($rows) * self::S_ROW + self::S_AXIS;
        $base = self::S_TOP + count($rows) * self::S_ROW;

        $ticks = [];
        for ($i = 0; $i * $step <= $top + 1e-9; $i++) {
            $v = $i * $step;
            $ticks[] = ['value' => $v, 'x' => $x($v), 'text' => self::num($v)];
        }

        $out = [];
        foreach (array_values($rows) as $i => $r) {
            $y = self::S_TOP + $i * self::S_ROW;
            $cy = $y + self::S_ROW / 2;
            $name = (string) $r['stage'];
            $short = mb_strlen($name) > self::NAME_CHARS ? rtrim(mb_substr($name, 0, self::NAME_CHARS - 1)) . '...' : $name;
            $row = [
                'stage' => $name,
                'short' => $short,
                'y' => $y,
                'cy' => $cy,
                'h' => self::S_ROW,
                'slowest' => $slowestId !== null && $r['stage_id'] === $slowestId,
                'has' => $r['median_days'] !== null,
                'median' => $r['median_days'],
                'p90' => $r['p90_days'],
            ];
            if ($row['has']) {
                $x1 = $x($r['median_days']);
                $x2 = $x($r['p90_days']);
                $row['bar'] = self::hbar(self::S_LEFT, $cy - self::S_BAR / 2, $x1 - self::S_LEFT, self::S_BAR);
                $row['x_median'] = $x1;
                $row['x_p90'] = $x2;
                $row['x_text'] = max($x1, $x2) + 10;
            }
            $out[] = $row;
        }

        return [
            'width' => self::WIDTH,
            'height' => $height,
            'left' => self::S_LEFT,
            'right' => self::S_LEFT + $plotW,
            'top' => self::S_TOP,
            'base' => $base,
            'ticks' => $ticks,
            'rows' => $out,
            'empty' => $max <= 0 && !array_filter(array_column($out, 'has')),
        ];
    }

    const W_HEIGHT = 170;
    const W_LEFT = 40;
    const W_RIGHT = 8;
    const W_TOP = 22;
    const W_BOTTOM = 30;
    const W_MAX_BAR = 34;

    /**
     * Columns, one per week.
     *
     * @param array $weeks rows of ['start', 'label', 'long', 'files']
     */
    public static function weeks(array $weeks)
    {
        $n = count($weeks);
        $plotW = self::WIDTH - self::W_LEFT - self::W_RIGHT;
        $plotH = self::W_HEIGHT - self::W_TOP - self::W_BOTTOM;
        $base = self::W_TOP + $plotH;
        $max = 0;
        foreach ($weeks as $w) {
            $max = max($max, (int) $w['files']);
        }
        list($top, $step) = VolumeChart::niceScale($max);
        $y = function ($v) use ($top, $plotH) {
            return round(self::W_TOP + $plotH - ($v / $top) * $plotH, 2);
        };
        $ticks = [];
        for ($v = 0; $v <= $top; $v += $step) {
            $ticks[] = ['value' => $v, 'y' => $y($v)];
        }
        $slot = $n ? $plotW / $n : $plotW;
        $barW = min(self::W_MAX_BAR, max(3, $slot * 0.62));
        $every = max(1, (int) ceil(64 / max($slot, 0.01)));
        $out = [];
        foreach (array_values($weeks) as $i => $w) {
            $cx = self::W_LEFT + $i * $slot + $slot / 2;
            $row = [
                'i' => $i,
                'label' => $w['label'],
                'long' => $w['long'],
                'files' => (int) $w['files'],
                'x0' => round(self::W_LEFT + $i * $slot, 2),
                'w' => round($slot, 2),
                'cx' => round($cx, 2),
                'y' => $y($w['files']),
                'bar' => self::column($cx - $barW / 2, $y($w['files']), $barW, $base),
                'show_label' => $i % $every === 0,
                'peak' => false,
            ];
            $out[] = $row;
        }
        // Every week that reaches the highest count is a peak, so a tie is never hidden.
        foreach ($out as $i => $row) {
            $out[$i]['peak'] = $max > 0 && $row['files'] === $max;
        }
        return [
            'width' => self::WIDTH,
            'height' => self::W_HEIGHT,
            'left' => self::W_LEFT,
            'right' => self::WIDTH - self::W_RIGHT,
            'base' => $base,
            'ticks' => $ticks,
            'weeks' => $out,
            'empty' => $max === 0,
        ];
    }

    /**
     * Axis top and step for a day scale: a clean step (1, 2 or 5 times a power
     * of ten, or 0.5 for short spans) with at most five gridlines.
     */
    public static function scale($max)
    {
        if ($max <= 2) {
            return [max(0.5, ceil($max * 2) / 2), 0.5];
        }
        return VolumeChart::niceScale((int) ceil($max));
    }

    /** A number with at most one decimal, without a trailing ".0". */
    public static function num($v)
    {
        $s = number_format((float) $v, 1);
        return substr($s, -2) === '.0' ? substr($s, 0, -2) : $s;
    }

    /** Horizontal bar anchored at the left, 4-unit rounded right end. Null for zero width. */
    protected static function hbar($x, $y, $w, $h)
    {
        if ($w <= 0.01) {
            return null;
        }
        $r = min(4, $h / 2, $w);
        $f = function ($v) {
            return round($v, 2);
        };
        return 'M' . $f($x) . ',' . $f($y)
            . 'H' . $f($x + $w - $r)
            . 'Q' . $f($x + $w) . ',' . $f($y) . ' ' . $f($x + $w) . ',' . $f($y + $r)
            . 'V' . $f($y + $h - $r)
            . 'Q' . $f($x + $w) . ',' . $f($y + $h) . ' ' . $f($x + $w - $r) . ',' . $f($y + $h)
            . 'H' . $f($x) . 'Z';
    }

    /** Column anchored at the baseline, 4-unit rounded top. Null for zero. */
    protected static function column($x, $y, $w, $base)
    {
        $h = $base - $y;
        if ($h <= 0.01) {
            return null;
        }
        $r = min(4, $w / 2, $h);
        $f = function ($v) {
            return round($v, 2);
        };
        return 'M' . $f($x) . ',' . $f($base)
            . 'V' . $f($y + $r)
            . 'Q' . $f($x) . ',' . $f($y) . ' ' . $f($x + $r) . ',' . $f($y)
            . 'H' . $f($x + $w - $r)
            . 'Q' . $f($x + $w) . ',' . $f($y) . ' ' . $f($x + $w) . ',' . $f($y + $r)
            . 'V' . $f($base) . 'Z';
    }
}

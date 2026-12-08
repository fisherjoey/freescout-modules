<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Services;

use Carbon\Carbon;

/**
 * Geometry for the volume chart (inline SVG, no library). Pure layout: it
 * takes the day rows ReportService::volume() already computed and returns
 * coordinates. It never changes a number.
 */
class VolumeChart
{
    const WIDTH = 960;
    const HEIGHT = 280;
    const LEFT = 40;
    const RIGHT = 8;
    const TOP = 14;
    const BOTTOM = 34;

    /** Longest range still drawn as paired columns; longer ranges are drawn as lines. */
    const MAX_BAR_DAYS = 62;

    /** Widest a column may be, in SVG units. */
    const MAX_BAR = 14;

    /** Gap between the two columns of one day. */
    const GAP = 2;

    /**
     * @param array $days rows of ['date' => 'Y-m-d', 'created' => int, 'closed' => int]
     */
    public static function build(array $days)
    {
        $n = count($days);
        $plotW = self::WIDTH - self::LEFT - self::RIGHT;
        $plotH = self::HEIGHT - self::TOP - self::BOTTOM;
        $base = self::TOP + $plotH;

        $max = 0;
        foreach ($days as $d) {
            $max = max($max, (int) $d['created'], (int) $d['closed']);
        }
        list($top, $step) = self::niceScale($max);
        $y = function ($v) use ($top, $plotH) {
            return round(self::TOP + $plotH - ($v / $top) * $plotH, 2);
        };

        $ticks = [];
        for ($v = 0; $v <= $top; $v += $step) {
            $ticks[] = ['value' => $v, 'y' => $y($v)];
        }

        $slot = $n ? $plotW / $n : $plotW;
        $mode = $n > self::MAX_BAR_DAYS ? 'lines' : 'bars';
        $barW = min(self::MAX_BAR, max(1.5, ($slot * 0.72 - self::GAP) / 2));

        $out = [];
        $created = [];
        $closed = [];
        foreach (array_values($days) as $i => $d) {
            $x0 = self::LEFT + $i * $slot;
            $cx = $x0 + $slot / 2;
            $c = Carbon::createFromFormat('Y-m-d', $d['date']);
            $row = [
                'i' => $i,
                'date' => $d['date'],
                'short' => $c->format('M j'),
                'long' => $c->format('l, F j, Y'),
                'created' => (int) $d['created'],
                'closed' => (int) $d['closed'],
                'x0' => round($x0, 2),
                'w' => round($slot, 2),
                'cx' => round($cx, 2),
            ];
            if ($mode === 'bars') {
                $row['bars'] = [
                    'created' => self::bar($cx - self::GAP / 2 - $barW, $y($d['created']), $barW, $base),
                    'closed' => self::bar($cx + self::GAP / 2, $y($d['closed']), $barW, $base),
                ];
            }
            $row['y_created'] = $y($d['created']);
            $row['y_closed'] = $y($d['closed']);
            $created[] = round($cx, 2) . ',' . $row['y_created'];
            $closed[] = round($cx, 2) . ',' . $row['y_closed'];
            $out[] = $row;
        }

        // Date labels at least ~72 units apart, always including the first day.
        $every = max(1, (int) ceil(72 / max($slot, 0.01)));
        $labels = [];
        foreach ($out as $row) {
            if ($row['i'] % $every === 0) {
                $labels[] = ['x' => $row['cx'], 'text' => $row['short']];
            }
        }

        return [
            'width' => self::WIDTH,
            'height' => self::HEIGHT,
            'left' => self::LEFT,
            'right' => self::WIDTH - self::RIGHT,
            'top' => self::TOP,
            'base' => $base,
            'mode' => $mode,
            'ticks' => $ticks,
            'labels' => $labels,
            'days' => $out,
            'line_created' => implode(' ', $created),
            'line_closed' => implode(' ', $closed),
            'empty' => $max === 0,
        ];
    }

    /**
     * Axis top and step: a clean step (1, 2 or 5 times a power of ten) giving
     * at most five gridlines, and a top that is a whole number of steps.
     */
    public static function niceScale($max)
    {
        $max = max(1, (int) $max);
        $mag = 1;
        while (true) {
            foreach ([1, 2, 5] as $m) {
                $step = $m * $mag;
                if ((int) ceil($max / $step) <= 4) {
                    return [$step * (int) ceil($max / $step), $step];
                }
            }
            $mag *= 10;
        }
    }

    /**
     * SVG path of a column: square at the baseline, 4-unit rounded data end.
     * Null for a zero value, so nothing is drawn.
     */
    protected static function bar($x, $y, $w, $base)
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

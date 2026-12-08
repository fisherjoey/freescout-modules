<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Unit;

use Modules\Reports\Services\VolumeChart;
use PHPUnit\Framework\TestCase;

class VolumeChartTest extends TestCase
{
    private function days($n, $created = 0, $closed = 0)
    {
        $out = [];
        $d = new \DateTime('2026-06-01');
        for ($i = 0; $i < $n; $i++) {
            $out[] = ['date' => $d->format('Y-m-d'), 'created' => $created, 'closed' => $closed];
            $d->modify('+1 day');
        }
        return $out;
    }

    public function test_axis_uses_clean_steps_and_covers_the_maximum()
    {
        $this->assertSame([1, 1], VolumeChart::niceScale(0));
        $this->assertSame([4, 1], VolumeChart::niceScale(4));
        $this->assertSame([8, 2], VolumeChart::niceScale(7));
        $this->assertSame([20, 5], VolumeChart::niceScale(17));
        $this->assertSame([400, 100], VolumeChart::niceScale(312));
    }

    public function test_bars_for_a_month_and_nothing_drawn_for_zero()
    {
        $days = $this->days(30);
        $days[3]['created'] = 7;
        $c = VolumeChart::build($days);
        $this->assertSame('bars', $c['mode']);
        $this->assertCount(30, $c['days']);
        $this->assertNotNull($c['days'][3]['bars']['created']);
        $this->assertNull($c['days'][3]['bars']['closed'], 'a zero draws no bar');
        $this->assertNull($c['days'][0]['bars']['created']);
        $this->assertSame(7, $c['days'][3]['created'], 'numbers pass through unchanged');
        $this->assertFalse($c['empty']);
        $this->assertSame(8, end($c['ticks'])['value']);
    }

    public function test_long_ranges_are_lines_and_labels_do_not_crowd()
    {
        $c = VolumeChart::build($this->days(120, 2, 1));
        $this->assertSame('lines', $c['mode']);
        $this->assertCount(120, explode(' ', $c['line_created']));
        $this->assertLessThanOrEqual(14, count($c['labels']));
        $this->assertSame('Jun 1', $c['labels'][0]['text']);
    }

    public function test_empty_period_is_flagged()
    {
        $this->assertTrue(VolumeChart::build($this->days(7))['empty']);
    }
}

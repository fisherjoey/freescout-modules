<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Unit;

use Modules\Reports\Services\FileCharts;
use Modules\Reports\Services\FileReports;
use PHPUnit\Framework\TestCase;

class FileChartsTest extends TestCase
{
    private function row($id, $name, $m, $p)
    {
        return ['stage_id' => $id, 'stage' => $name, 'median_days' => $m, 'p90_days' => $p];
    }

    public function test_stage_bars_keep_order_flag_the_slowest_and_skip_rows_without_times()
    {
        $c = FileCharts::stages([
            $this->row(1, 'Intake', 1.5, 2.0),
            $this->row(2, 'Prep', 5.0, 10.0),
            $this->row(3, 'A stage name that is far too long to fit', null, null),
        ], 2);
        $this->assertSame(['Intake', 'Prep', 'A stage name that is far too long to fit'], array_column($c['rows'], 'stage'));
        $this->assertSame([false, true, false], array_column($c['rows'], 'slowest'));
        $this->assertFalse($c['rows'][2]['has']);
        $this->assertArrayNotHasKey('bar', $c['rows'][2]);
        $this->assertSame('A stage name that is fa...', $c['rows'][2]['short']);
        $this->assertSame(10, end($c['ticks'])['value']);
        // The 90th percentile whisker ends where 10 days sits on the axis.
        $this->assertSame(end($c['ticks'])['x'], $c['rows'][1]['x_p90']);
        $this->assertLessThan($c['rows'][1]['x_median'], $c['rows'][0]['x_median']);
        $this->assertFalse($c['empty']);
    }

    public function test_small_day_values_get_half_day_steps_and_numbers_drop_trailing_zero()
    {
        $this->assertSame([0.5, 0.5], FileCharts::scale(0.2));
        $this->assertSame([1.5, 0.5], FileCharts::scale(1.5));
        $this->assertSame([4, 1], FileCharts::scale(3.2));
        $this->assertSame('2', FileCharts::num(2.0));
        $this->assertSame('2.5', FileCharts::num(2.5));
    }

    public function test_week_columns_mark_the_peak_and_draw_nothing_for_zero()
    {
        $weeks = [];
        foreach ([1, 0, 3, 3] as $i => $n) {
            $weeks[] = ['start' => "2026-06-0$i", 'label' => "W$i", 'long' => "Week $i", 'files' => $n];
        }
        $c = FileCharts::weeks($weeks);
        $this->assertSame([false, false, true, true], array_column($c['weeks'], 'peak'), 'every tied peak is marked');
        $this->assertNull($c['weeks'][1]['bar']);
        $this->assertNotNull($c['weeks'][2]['bar']);
        $this->assertFalse($c['empty']);
        $this->assertTrue(FileCharts::weeks([['start' => 'x', 'label' => 'x', 'long' => 'x', 'files' => 0]])['empty']);
    }

    public function test_peak_stage_choice()
    {
        $stages = [
            5 => ['id' => 5, 'name' => 'Done', 'final' => true],
            6 => ['id' => 6, 'name' => 'Intake', 'final' => false],
            7 => ['id' => 7, 'name' => ' prep ', 'final' => false],
        ];
        $this->assertSame(7, FileReports::peakStage($stages, null)['id']);
        $this->assertSame(6, FileReports::peakStage($stages, 6)['id']);
        $this->assertSame(7, FileReports::peakStage($stages, 99)['id']);
        unset($stages[7]);
        $this->assertSame(6, FileReports::peakStage($stages, null)['id']);
        $this->assertNull(FileReports::peakStage([], null));
    }
}

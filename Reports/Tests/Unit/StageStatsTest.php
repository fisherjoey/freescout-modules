<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Unit;

use Modules\Reports\Services\Stats;
use PHPUnit\Framework\TestCase;

/**
 * Exact numbers for the stage maths: time in stages, the slowest stage,
 * completed files and due-date groups.
 */
class StageStatsTest extends TestCase
{
    const D = 86400;

    /** A finished visit of $days days to stage $s, starting at day $start. */
    private function v($s, $days, $start = 0, $file = 1)
    {
        return ['file_id' => $file, 'stage_id' => $s, 'entered' => $start * self::D, 'left' => ($start + $days) * self::D];
    }

    private function open($s, $start, $file = 1)
    {
        return ['file_id' => $file, 'stage_id' => $s, 'entered' => $start * self::D, 'left' => null];
    }

    public function test_odd_count_median_and_p90()
    {
        $t = Stats::stageTimes([$this->v(1, 5), $this->v(1, 1), $this->v(1, 3)], 100 * self::D);
        $this->assertSame(['visits' => 3, 'median_days' => 3.0, 'p90_days' => 5.0, 'open' => 0, 'open_avg_days' => null], $t[1]);
    }

    public function test_even_count_median_is_mean_of_the_two_middle_values()
    {
        $t = Stats::stageTimes([$this->v(2, 4), $this->v(2, 1), $this->v(2, 2), $this->v(2, 3)], 0);
        $this->assertSame(2.5, $t[2]['median_days']);
        $this->assertSame(4.0, $t[2]['p90_days']);  // rank ceil(3.6) = 4
    }

    public function test_p90_uses_nearest_rank_on_ten_visits()
    {
        $visits = [];
        foreach (range(1, 10) as $d) {
            $visits[] = $this->v(1, $d);
        }
        $t = Stats::stageTimes($visits, 0);
        $this->assertSame(9.0, $t[1]['p90_days']);   // rank 9, not 10 and not an interpolated 9.1
        $this->assertSame(5.5, $t[1]['median_days']);
        $visits[] = $this->v(1, 11);
        $this->assertSame(10.0, Stats::stageTimes($visits, 0)[1]['p90_days']); // rank ceil(9.9) = 10
    }

    public function test_ties()
    {
        $t = Stats::stageTimes([$this->v(1, 2), $this->v(1, 2), $this->v(1, 2), $this->v(1, 9)], 0);
        $this->assertSame(2.0, $t[1]['median_days']);
        $this->assertSame(9.0, $t[1]['p90_days']);
    }

    public function test_one_data_point_is_both_median_and_p90()
    {
        $t = Stats::stageTimes([['stage_id' => 4, 'entered' => 0, 'left' => 129600]], 0); // 1.5 days
        $this->assertSame(['visits' => 1, 'median_days' => 1.5, 'p90_days' => 1.5, 'open' => 0, 'open_avg_days' => null], $t[4]);
    }

    public function test_no_data_gives_no_rows()
    {
        $this->assertSame([], Stats::stageTimes([], 1000));
    }

    public function test_open_visits_are_left_out_of_the_median_and_averaged_separately()
    {
        // Finished: 2 and 4 days. Open since day 10 and day 14, now is day 20: 10 and 6 days so far.
        $t = Stats::stageTimes([$this->v(1, 2), $this->v(1, 4), $this->open(1, 10), $this->open(1, 14)], 20 * self::D);
        $this->assertSame(['visits' => 2, 'median_days' => 3.0, 'p90_days' => 4.0, 'open' => 2, 'open_avg_days' => 8.0], $t[1]);
    }

    public function test_stage_with_only_open_visits_has_no_median()
    {
        $t = Stats::stageTimes([$this->open(3, 0)], 2 * self::D);
        $this->assertSame(['visits' => 0, 'median_days' => null, 'p90_days' => null, 'open' => 1, 'open_avg_days' => 2.0], $t[3]);
    }

    public function test_back_and_forth_visits_count_separately()
    {
        // One file: Prep 2 days, Review 1 day, back to Prep 6 days, Review 3 days.
        $t = Stats::stageTimes([
            $this->v(2, 2, 0), $this->v(3, 1, 2), $this->v(2, 6, 3), $this->v(3, 3, 9),
        ], 0);
        $this->assertSame(2, $t[2]['visits']);
        $this->assertSame(4.0, $t[2]['median_days']);  // (2 + 6) / 2, not one visit of 8
        $this->assertSame(6.0, $t[2]['p90_days']);
        $this->assertSame(2, $t[3]['visits']);
        $this->assertSame(2.0, $t[3]['median_days']);
    }

    public function test_a_visit_ending_before_it_started_counts_as_zero()
    {
        $t = Stats::stageTimes([['stage_id' => 1, 'entered' => 500, 'left' => 100]], 0);
        $this->assertSame(0.0, $t[1]['median_days']);
    }

    public function test_slowest_stage_is_highest_median_then_higher_p90()
    {
        $rows = [
            ['stage_id' => 1, 'median_days' => 2.0, 'p90_days' => 8.0],
            ['stage_id' => 2, 'median_days' => null, 'p90_days' => null],
            ['stage_id' => 3, 'median_days' => 4.5, 'p90_days' => 5.0],
            ['stage_id' => 4, 'median_days' => 4.5, 'p90_days' => 7.0],
            ['stage_id' => 5, 'median_days' => 4.5, 'p90_days' => 7.0],
        ];
        $this->assertSame(4, Stats::slowest($rows));  // tie on median, higher p90, first of equals
        $this->assertNull(Stats::slowest([['stage_id' => 2, 'median_days' => null, 'p90_days' => null]]));
        $this->assertNull(Stats::slowest([]));
    }

    public function test_completed_files_are_timed_from_their_first_stage()
    {
        $final = [9];
        $visits = [
            // File 1: starts day 0 (before the period), reaches Complete on day 12.
            $this->v(1, 5, 0, 1), $this->v(2, 7, 5, 1), $this->open(9, 12, 1),
            // File 2: starts day 8, Complete on day 11.
            $this->v(1, 3, 8, 2), $this->open(9, 11, 2),
            // File 3: never completed.
            $this->v(1, 2, 8, 3), $this->open(2, 10, 3),
            // File 4: completed on day 5, before the period.
            $this->v(1, 5, 0, 4), $this->open(9, 5, 4),
        ];
        $c = Stats::completions($visits, $final, 10 * self::D, 20 * self::D);
        $this->assertSame([1, 2], array_keys($c));
        $this->assertSame(12 * self::D, $c[1]['seconds']);
        $this->assertSame(3 * self::D, $c[2]['seconds']);
        $this->assertSame(7.5, Stats::days(Stats::median(array_column($c, 'seconds'))));
    }

    public function test_period_bounds_are_inclusive_and_reopened_files_use_the_last_completion()
    {
        $visits = [
            $this->v(1, 2, 0, 1), ['file_id' => 1, 'stage_id' => 9, 'entered' => 2 * self::D, 'left' => 3 * self::D],
            $this->v(1, 1, 3, 1), $this->open(9, 4, 1),                         // back to work, completed again on day 4
            $this->v(1, 6, 0, 2), $this->open(9, 6, 2),                         // completed exactly at the end bound
        ];
        $c = Stats::completions($visits, [9], 2 * self::D, 6 * self::D);
        $this->assertSame(4 * self::D, $c[1]['seconds']);
        $this->assertSame(6 * self::D, $c[2]['seconds']);
        $this->assertSame([], Stats::completions($visits, [9], 6 * self::D + 1, 9 * self::D));
        $this->assertSame([], Stats::completions($visits, [], 0, 9 * self::D), 'no final stage, nothing is completed');
    }

    public function test_completion_is_credited_to_the_owner_of_the_last_stage_left()
    {
        $visits = [
            $this->v(1, 2, 0, 1) + ['owner' => 7],
            $this->v(2, 3, 2, 1) + ['owner' => 8],
            $this->open(9, 5, 1),
            $this->v(1, 1, 0, 2) + ['owner' => null],
            $this->open(9, 1, 2),
        ];
        $c = Stats::completions($visits, [9], 0, 10 * self::D);
        $this->assertSame(8, $c[1]['by']);
        $this->assertNull($c[2]['by']);
    }

    public function test_due_buckets_and_their_boundaries()
    {
        $today = '2026-06-15';
        $this->assertSame('late', Stats::dueBucket('2026-06-14', $today));
        $this->assertSame('week', Stats::dueBucket('2026-06-15', $today), 'due today is not late');
        $this->assertSame('week', Stats::dueBucket('2026-06-22', $today));
        $this->assertSame('month', Stats::dueBucket('2026-06-23', $today));
        $this->assertSame('month', Stats::dueBucket('2026-07-15', $today));   // 30 days
        $this->assertSame('later', Stats::dueBucket('2026-07-16', $today));   // 31 days
        $this->assertSame('none', Stats::dueBucket(null, $today));
        $this->assertSame(-365, Stats::daysLeft('2025-06-15', $today));
        $this->assertSame(17, Stats::daysLeft('2026-07-02 00:00:00', $today));
        $this->assertSame(['late', 'week', 'month', 'later', 'none'], Stats::DUE_BUCKETS);
    }
}

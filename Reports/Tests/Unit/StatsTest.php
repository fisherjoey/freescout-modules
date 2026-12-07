<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Unit;

use Modules\Reports\Services\Stats;
use PHPUnit\Framework\TestCase;

class StatsTest extends TestCase
{
    public function test_median_of_empty_list_is_null()
    {
        $this->assertNull(Stats::median([]));
    }

    public function test_median_of_one_value_is_that_value()
    {
        $this->assertSame(42, Stats::median([42]));
    }

    public function test_median_of_odd_count_is_middle_value_after_sorting()
    {
        $this->assertSame(3, Stats::median([5, 1, 3]));
    }

    public function test_median_of_even_count_is_mean_of_two_middle_values()
    {
        $this->assertSame(2.5, Stats::median([4, 1, 3, 2]));
        $this->assertSame(9000, Stats::median([3600, 7200, 10800, 36000]));
    }

    public function test_median_with_ties()
    {
        $this->assertSame(2, Stats::median([2, 9, 2, 2]));
        $this->assertSame(7, Stats::median([7, 7]));
    }

    public function test_percentile_of_empty_list_is_null()
    {
        $this->assertNull(Stats::percentile([], 90));
    }

    public function test_percentile_of_one_value_is_that_value()
    {
        $this->assertSame(5, Stats::percentile([5], 90));
        $this->assertSame(5, Stats::percentile([5], 1));
    }

    public function test_p90_uses_nearest_rank()
    {
        // rank = ceil(0.9 * n)
        $this->assertSame(9, Stats::percentile(range(1, 10), 90));   // rank 9
        $this->assertSame(10, Stats::percentile(range(1, 11), 90));  // rank ceil(9.9) = 10
        $this->assertSame(18, Stats::percentile(range(1, 20), 90));  // rank 18
        $this->assertSame(36000, Stats::percentile([36000, 3600, 10800, 7200], 90)); // rank ceil(3.6) = 4
        $this->assertSame(2, Stats::percentile([1, 2], 90));         // rank ceil(1.8) = 2
    }

    public function test_p90_with_ties_and_an_outlier()
    {
        $this->assertSame(100, Stats::percentile([5, 5, 5, 5, 100], 90)); // rank ceil(4.5) = 5
        $this->assertSame(5, Stats::percentile([5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 100], 90)); // rank 10 of 11
    }

    public function test_p50_and_p100_bounds()
    {
        $this->assertSame(2, Stats::percentile([1, 2, 3, 4], 50));
        $this->assertSame(4, Stats::percentile([1, 2, 3, 4], 100));
        $this->assertSame(1, Stats::percentile([4, 3, 2, 1], 0));
    }

    public function test_unit_conversions()
    {
        $this->assertSame(1.5, Stats::hours(5400));
        $this->assertSame(0.33, Stats::hours(1200));
        $this->assertNull(Stats::hours(null));
        $this->assertSame(5.5, Stats::days(475200));
        $this->assertNull(Stats::days(null));
        $this->assertNull(Stats::mean([]));
        $this->assertSame(2, Stats::mean([1, 3]));
    }
}

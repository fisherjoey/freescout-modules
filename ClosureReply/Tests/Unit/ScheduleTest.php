<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests\Unit;

use Modules\ClosureReply\Services\Schedule;
use PHPUnit\Framework\TestCase;

/**
 * Schedule maths in America/Edmonton.
 *
 * Fixed UTC instants are used where the time zone database is settled:
 * DST started Sunday March 8 2026 at 02:00 (MST -07:00 to MDT -06:00) and
 * ended Sunday November 2 2025 at 02:00 (MDT to MST). PHP's database 2026.6
 * has Alberta on UTC-6 all year from November 1 2026, so later winter dates
 * are checked against local wall-clock times, which follow whatever database
 * PHP ships.
 */
class ScheduleTest extends TestCase
{
    const TZ = 'America/Edmonton';

    private function local($s)
    {
        return (new \DateTimeImmutable($s, new \DateTimeZone(self::TZ)))->getTimestamp();
    }

    private function utc($s)
    {
        return (new \DateTimeImmutable($s, new \DateTimeZone('UTC')))->getTimestamp();
    }

    private function iso($ts)
    {
        return $ts === null ? null : gmdate('Y-m-d H:i', $ts) . 'Z';
    }

    /** Mon-Fri 10:00-16:00, weekends closed. */
    private function weekdays($from = '10:00', $to = '16:00')
    {
        return [1 => [$from, $to], 2 => [$from, $to], 3 => [$from, $to], 4 => [$from, $to], 5 => [$from, $to], 6 => null, 7 => null];
    }

    private function everyDay($from, $to)
    {
        $h = [];
        for ($d = 1; $d <= 7; $d++) {
            $h[$d] = [$from, $to];
        }
        return $h;
    }

    private function winter($hours = null)
    {
        return new Schedule(self::TZ, [['start' => '2026-12-24', 'end' => '2027-01-05', 'label' => 'Winter break']], $hours);
    }

    public function test_no_hours_and_no_closures_is_empty_and_never_closed()
    {
        $s = new Schedule(self::TZ, [], null);
        $this->assertTrue($s->isEmpty());
        $this->assertNull($s->closedPeriodAt($this->local('2026-12-25 12:00')));
        $this->assertSame([], $s->transitions($this->local('2026-12-25 12:00')));
    }

    public function test_end_date_is_inclusive()
    {
        $s = $this->winter($this->weekdays());
        // Tuesday Jan 5 2027 is the last closure day: closed even inside office hours.
        $this->assertFalse($s->isOpenAt($this->local('2027-01-05 15:00')));
        $this->assertFalse($s->isOpenAt($this->local('2027-01-05 10:00')));
        $this->assertTrue($s->isOpenAt($this->local('2027-01-06 10:00')));
        // The first day is closed too, the day before is a normal day.
        $this->assertFalse($s->isOpenAt($this->local('2026-12-24 11:00')));
        $this->assertTrue($s->isOpenAt($this->local('2026-12-23 15:59')));
    }

    public function test_closure_across_the_year_boundary_reopens_at_the_next_office_hour()
    {
        $s = $this->winter($this->weekdays());
        $p = $s->closedPeriodAt($this->local('2026-12-31 12:00'));
        $this->assertSame($this->local('2027-01-06 10:00'), $p['reopen_at']);
        $this->assertSame('Winter break', $p['label']);
        $this->assertSame('closure', $p['reason']);
        $this->assertSame('Wednesday, January 6, 2027 at 10:00 AM', $s->formatHuman($p['reopen_at']));
    }

    public function test_closure_without_hours_reopens_at_local_midnight_after_the_last_day()
    {
        $s = $this->winter(null);
        $p = $s->closedPeriodAt($this->local('2027-01-05 23:59'));
        $this->assertSame($this->local('2027-01-06 00:00'), $p['reopen_at']);
        $this->assertSame('Wednesday, January 6, 2027', $s->formatHuman($p['reopen_at']));
        $this->assertTrue($s->isOpenAt($this->local('2027-01-06 00:00')));
        $this->assertTrue($s->isOpenAt($this->local('2026-12-23 23:59')));
        $this->assertFalse($s->isOpenAt($this->local('2026-12-24 00:00')));
    }

    public function test_evening_before_a_closure_runs_into_it_and_carries_its_label()
    {
        $s = $this->winter($this->weekdays());
        // Wednesday Dec 23 after hours: closed by hours, then the closure starts.
        $evening = $s->closedPeriodAt($this->local('2026-12-23 17:00'));
        $inside = $s->closedPeriodAt($this->local('2027-01-02 09:00'));
        $this->assertSame($inside['reopen_at'], $evening['reopen_at']);
        $this->assertSame('Winter break', $evening['label']);
        $this->assertSame('closure', $evening['reason']);
    }

    public function test_outside_weekly_hours_without_a_closure()
    {
        $s = new Schedule(self::TZ, [], $this->weekdays());
        $p = $s->closedPeriodAt($this->local('2026-12-07 17:30'));
        $this->assertSame($this->local('2026-12-08 10:00'), $p['reopen_at']);
        $this->assertSame('', $p['label']);
        $this->assertSame('hours', $p['reason']);
        // Friday evening to Monday morning.
        $this->assertSame($this->local('2026-12-14 10:00'), $s->closedPeriodAt($this->local('2026-12-11 16:00'))['reopen_at']);
        $this->assertSame($this->local('2026-12-14 10:00'), $s->closedPeriodAt($this->local('2026-12-12 12:00'))['reopen_at']);
    }

    public function test_boundaries_are_open_at_opening_and_closed_at_closing()
    {
        $s = new Schedule(self::TZ, [], $this->weekdays());
        $this->assertFalse($s->isOpenAt($this->local('2026-12-08 09:59:59')));
        $this->assertTrue($s->isOpenAt($this->local('2026-12-08 10:00:00')));
        $this->assertTrue($s->isOpenAt($this->local('2026-12-08 15:59:59')));
        $this->assertFalse($s->isOpenAt($this->local('2026-12-08 16:00:00')));
        $this->assertNull($s->closedPeriodAt($this->local('2026-12-08 12:00')));
    }

    public function test_closure_ending_on_a_weekend()
    {
        // Friday June 19 to Saturday June 20.
        $c = [['start' => '2026-06-19', 'end' => '2026-06-20', 'label' => 'Staff day']];
        $with_hours = new Schedule(self::TZ, $c, $this->weekdays());
        $this->assertSame($this->local('2026-06-22 10:00'), $with_hours->closedPeriodAt($this->local('2026-06-19 11:00'))['reopen_at']);

        // No weekly hours: Sunday is a normal open day.
        $no_hours = new Schedule(self::TZ, $c, null);
        $reopen = $no_hours->closedPeriodAt($this->local('2026-06-19 11:00'))['reopen_at'];
        $this->assertSame($this->local('2026-06-21 00:00'), $reopen);
        $this->assertSame('Sunday, June 21, 2026', $no_hours->formatHuman($reopen));
    }

    public function test_reopen_skips_a_weekday_whose_hours_are_closed()
    {
        // Open Monday to Thursday only. A closure ending Thursday June 18
        // cannot reopen on Friday.
        $hours = $this->weekdays();
        $hours[5] = null;
        $s = new Schedule(self::TZ, [['start' => '2026-06-15', 'end' => '2026-06-18', 'label' => '']], $hours);
        $p = $s->closedPeriodAt($this->local('2026-06-16 11:00'));
        $this->assertSame($this->local('2026-06-22 10:00'), $p['reopen_at']);
        $this->assertSame('Monday, June 22, 2026 at 10:00 AM', $s->formatHuman($p['reopen_at']));
    }

    public function test_spring_forward_keeps_office_hours_on_local_time()
    {
        $s = new Schedule(self::TZ, [], $this->everyDay('10:00', '16:00'));
        // Saturday Mar 7 closes 16:00 MST = 23:00Z.
        $this->assertSame('2026-03-07 23:00Z', $this->iso($s->nextClose($this->local('2026-03-07 12:00'))));
        // 01:30 MST on Sunday Mar 8 (08:30Z): reopens 10:00 MDT = 16:00Z, not 17:00Z.
        $p = $s->closedPeriodAt($this->utc('2026-03-08 08:30'));
        $this->assertSame('2026-03-08 16:00Z', $this->iso($p['reopen_at']));
        $this->assertSame('Sunday, March 8, 2026 at 10:00 AM', $s->formatHuman($p['reopen_at']));
        // And closes at 16:00 MDT = 22:00Z.
        $this->assertSame('2026-03-08 22:00Z', $this->iso($s->nextClose($p['reopen_at'])));
        $this->assertTrue($s->isOpenAt($this->utc('2026-03-08 21:59')));
        $this->assertFalse($s->isOpenAt($this->utc('2026-03-08 22:00')));
    }

    public function test_spring_forward_closure_without_hours_is_one_hour_shorter()
    {
        $s = new Schedule(self::TZ, [['start' => '2026-03-07', 'end' => '2026-03-08', 'label' => '']], null);
        $t = $s->transitions($this->local('2026-03-06 12:00'), 2);
        $this->assertSame('2026-03-07 07:00Z', $this->iso($t[0]['at']));
        $this->assertFalse($t[0]['open']);
        $this->assertSame('2026-03-09 06:00Z', $this->iso($t[1]['at']));
        $this->assertTrue($t[1]['open']);
        $this->assertSame(47 * 3600, $t[1]['at'] - $t[0]['at']);
    }

    public function test_hours_spanning_the_skipped_hour_are_two_hours_long()
    {
        $s = new Schedule(self::TZ, [], $this->everyDay('01:00', '04:00'));
        $this->assertSame('2026-03-08 08:00Z', $this->iso($s->nextOpen($this->utc('2026-03-08 07:00'))));
        $this->assertSame('2026-03-08 10:00Z', $this->iso($s->nextClose($this->utc('2026-03-08 08:00'))));
        $this->assertTrue($s->isOpenAt($this->utc('2026-03-08 09:30')));
        $this->assertFalse($s->isOpenAt($this->utc('2026-03-08 10:00')));
    }

    public function test_fall_back_weekend_reopens_monday_on_standard_time()
    {
        $s = new Schedule(self::TZ, [], $this->weekdays());
        // Friday Oct 31 2025 closes 16:00 MDT = 22:00Z.
        $this->assertSame('2025-10-31 22:00Z', $this->iso($s->nextClose($this->utc('2025-10-31 18:00'))));
        // 01:30 happened twice on Nov 2 2025: 07:30Z (MDT) and 08:30Z (MST).
        // Both reopen Monday Nov 3 at 10:00 MST = 17:00Z.
        $first = $s->closedPeriodAt($this->utc('2025-11-02 07:30'));
        $second = $s->closedPeriodAt($this->utc('2025-11-02 08:30'));
        $this->assertSame('2025-11-03 17:00Z', $this->iso($first['reopen_at']));
        $this->assertSame($first['reopen_at'], $second['reopen_at']);
        $this->assertSame('Monday, November 3, 2025 at 10:00 AM', $s->formatHuman($first['reopen_at']));
    }

    public function test_hours_across_the_repeated_hour_are_five_hours_long()
    {
        $s = new Schedule(self::TZ, [], $this->everyDay('00:00', '04:00'));
        // Nov 2 2025: 00:00 MDT = 06:00Z, 04:00 MST = 11:00Z.
        $this->assertSame('2025-11-02 06:00Z', $this->iso($s->nextOpen($this->utc('2025-11-02 05:00'))));
        $this->assertSame('2025-11-02 11:00Z', $this->iso($s->nextClose($this->utc('2025-11-02 06:00'))));
        $this->assertTrue($s->isOpenAt($this->utc('2025-11-02 07:30')));
        $this->assertTrue($s->isOpenAt($this->utc('2025-11-02 08:30')));
        $this->assertFalse($s->isOpenAt($this->utc('2025-11-02 11:00')));
    }

    public function test_fall_back_closure_without_hours_is_one_hour_longer()
    {
        $s = new Schedule(self::TZ, [['start' => '2025-11-01', 'end' => '2025-11-02', 'label' => '']], null);
        $t = $s->transitions($this->utc('2025-10-31 18:00'), 2);
        $this->assertSame('2025-11-01 06:00Z', $this->iso($t[0]['at']));
        $this->assertSame('2025-11-03 07:00Z', $this->iso($t[1]['at']));
        $this->assertSame(49 * 3600, $t[1]['at'] - $t[0]['at']);
    }

    public function test_overlapping_and_touching_closures_are_merged()
    {
        $merged = Schedule::merge([
            ['start' => '2026-12-20', 'end' => '2026-12-21'],
            ['start' => '2026-12-01', 'end' => '2026-12-05'],
            ['start' => '2026-12-03', 'end' => '2026-12-10'],
            ['start' => '2026-12-11', 'end' => '2026-12-12'],
            ['start' => '2026-12-04', 'end' => '2026-12-04'],
        ]);
        $this->assertSame([['2026-12-01', '2026-12-12'], ['2026-12-20', '2026-12-21']], $merged);

        $s = new Schedule(self::TZ, [
            ['start' => '2026-12-24', 'end' => '2026-12-31', 'label' => 'A'],
            ['start' => '2026-12-28', 'end' => '2027-01-05', 'label' => 'B'],
        ], null);
        $t = $s->transitions($this->local('2026-12-20 12:00'), 2);
        $this->assertSame($this->local('2026-12-24 00:00'), $t[0]['at']);
        $this->assertSame($this->local('2027-01-06 00:00'), $t[1]['at']);
        $this->assertSame('A', $s->closedPeriodAt($this->local('2026-12-25 12:00'))['label']);
        $this->assertSame('B', $s->closedPeriodAt($this->local('2027-01-02 12:00'))['label']);
    }

    public function test_label_prefers_a_labelled_closure_in_the_period()
    {
        $s = new Schedule(self::TZ, [
            ['start' => '2026-12-24', 'end' => '2026-12-26', 'label' => ''],
            ['start' => '2026-12-27', 'end' => '2027-01-05', 'label' => 'Winter break'],
        ], null);
        $this->assertSame('Winter break', $s->closedPeriodAt($this->local('2026-12-24 12:00'))['label']);
    }

    public function test_ten_transitions_alternate_over_a_normal_week()
    {
        $s = new Schedule(self::TZ, [], $this->weekdays());
        $t = $s->transitions($this->local('2026-12-07 09:00'), 10);
        $this->assertCount(10, $t);
        $this->assertSame($this->local('2026-12-07 10:00'), $t[0]['at']);
        $this->assertTrue($t[0]['open']);
        $this->assertSame($this->local('2026-12-07 16:00'), $t[1]['at']);
        $this->assertFalse($t[1]['open']);
        $this->assertSame($this->local('2026-12-11 16:00'), $t[9]['at']);
        foreach ($t as $i => $row) {
            $this->assertSame($i % 2 === 0, $row['open']);
        }
    }

    public function test_never_open_has_no_reopen_date()
    {
        $s = new Schedule(self::TZ, [], [1 => null, 2 => null, 3 => null, 4 => null, 5 => null, 6 => null, 7 => null]);
        $p = $s->closedPeriodAt($this->local('2026-12-07 12:00'));
        $this->assertNull($p['reopen_at']);
        $this->assertSame([], $s->transitions($this->local('2026-12-07 12:00')));
    }

    public function test_invalid_time_zones_are_rejected()
    {
        foreach (['Mars/Olympus', '', '+02:00', 'america/edmonton ', null] as $tz) {
            try {
                new Schedule($tz, [], null);
                $this->fail('Accepted time zone ' . var_export($tz, true));
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('Invalid time zone', $e->getMessage());
            }
        }
        $this->assertInstanceOf(Schedule::class, new Schedule('UTC', [], null));
    }

    public function test_invalid_dates_and_hours_are_rejected()
    {
        $bad = [
            [[['start' => '2026-02-30', 'end' => '2026-03-01']], null],
            [[['start' => '2026-12-24', 'end' => '2026-12-23']], null],
            [[['start' => '12/24/2026', 'end' => '2026-12-25']], null],
            [[], [1 => ['22:00', '02:00']]],
            [[], [1 => ['10:00', '10:00']]],
            [[], [1 => ['24:00', '25:00']]],
            [[], [1 => ['9:00', '16:00']]],
        ];
        foreach ($bad as $i => $case) {
            try {
                new Schedule(self::TZ, $case[0], $case[1]);
                $this->fail('Accepted bad case ' . $i);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_parse_helpers_are_strict()
    {
        $this->assertSame('2028-02-29', Schedule::parseDate('2028-02-29'));
        $this->assertNull(Schedule::parseDate('2027-02-29'));
        $this->assertNull(Schedule::parseDate(' 2027-01-01'));
        $this->assertSame(600, Schedule::parseTime('10:00'));
        $this->assertSame(1439, Schedule::parseTime('23:59'));
        $this->assertNull(Schedule::parseTime('10:00:00'));
        $this->assertNull(Schedule::parseTime('10:60'));
    }

    public function test_same_rules_in_another_zone()
    {
        // Sanity check that nothing assumes Edmonton: Sydney is UTC+11 in December.
        $s = new Schedule('Australia/Sydney', [['start' => '2026-12-25', 'end' => '2026-12-25', 'label' => '']], null);
        $p = $s->closedPeriodAt($this->utc('2026-12-24 14:00'));
        $this->assertSame('2026-12-25 13:00Z', $this->iso($p['reopen_at']));
    }
}

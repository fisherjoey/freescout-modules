<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Carbon\Carbon;
use Modules\FileAlerts\Services\Notifier;
use Modules\FileAlerts\Services\PoolAlerts;
use Modules\FileAlerts\Tests\TestCase;

/** Feature A: one alert per person per file per hour, and no email in quiet hours. */
class RateLimitAndQuietHoursTest extends TestCase
{
    private $mb;
    private $ann;
    private $prep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->ann = $this->agent([$this->mb], 'Ann');
        $this->prep = $this->stage('Prep', 'pool');
    }

    public function test_second_alert_within_the_hour_is_dropped()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        $this->assertSame([$this->ann->id], PoolAlerts::fileEntered($file, $this->prep));
        $this->clockAt('2026-12-08 10:59');
        $this->assertSame([], PoolAlerts::fileEntered($file, $this->prep));
        $this->assertCount(1, $this->emails());
        $this->assertCount(1, $this->bellJobs($this->ann));
    }

    public function test_alert_comes_again_after_an_hour()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        $this->clockAt('2026-12-08 11:01');
        $this->assertSame([$this->ann->id], PoolAlerts::fileEntered($file, $this->prep));
        $this->assertCount(2, $this->emails());
    }

    public function test_the_hour_is_rolling_not_the_clock_hour()
    {
        $this->clockAt('2026-12-08 10:50');
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        $this->clockAt('2026-12-08 11:10'); // a new clock hour, but only 20 minutes later
        $this->assertSame([], PoolAlerts::fileEntered($file, $this->prep));
    }

    public function test_limit_is_per_file_and_per_person()
    {
        $bo = $this->agent([$this->mb], 'Bo');
        $one = $this->file($this->prep, ['mailbox' => $this->mb]);
        $two = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($one, $this->prep, $bo);
        $this->assertSame([$this->ann->id], PoolAlerts::fileEntered($two, $this->prep, $bo), 'another file');
        $this->assertSame([$bo->id], PoolAlerts::fileEntered($one, $this->prep, $this->ann), 'another person');
    }

    public function test_the_unique_key_stops_a_second_claim_in_the_same_hour_slot()
    {
        $this->assertTrue(PoolAlerts::claim(77, $this->ann->id));
        // Even if the "recent" check were skipped (a race), the hour slot is taken.
        \DB::table('fa_pool_alerts')->update(['created_at' => '2000-01-01 00:00:00']);
        $this->assertFalse(PoolAlerts::claim(77, $this->ann->id));
    }

    public function test_old_rows_are_pruned()
    {
        PoolAlerts::claim(1, $this->ann->id);
        $this->clockAt('2026-12-11 10:00');
        PoolAlerts::prune();
        $this->assertSame(0, \DB::table('fa_pool_alerts')->count());
    }

    private function sendAtLocal($local)
    {
        $at = Notifier::sendAt(Carbon::parse($local, self::TZ));
        return $at ? $at->copy()->setTimezone(self::TZ)->format('Y-m-d H:i') : null;
    }

    public function test_quiet_hours_hold_evening_email_until_seven()
    {
        $this->assertSame('2026-12-09 07:00', $this->sendAtLocal('2026-12-08 21:00'));
        $this->assertSame('2026-12-09 07:00', $this->sendAtLocal('2026-12-08 20:00'));
    }

    public function test_quiet_hours_hold_early_morning_email_until_seven_the_same_day()
    {
        $this->assertSame('2026-12-08 07:00', $this->sendAtLocal('2026-12-08 06:59'));
        $this->assertSame('2026-12-08 07:00', $this->sendAtLocal('2026-12-08 00:10'));
    }

    public function test_daytime_email_is_not_held()
    {
        $this->assertNull($this->sendAtLocal('2026-12-08 07:00'));
        $this->assertNull($this->sendAtLocal('2026-12-08 19:59'));
    }

    public function test_quiet_hours_use_their_own_time_zone()
    {
        // 21:00 UTC is mid-afternoon in Edmonton (not quiet) but 21:00 in London (quiet).
        $at = Carbon::parse('2026-12-08 21:00', 'UTC');
        $this->assertNull(Notifier::sendAt($at));
        \Option::set('filealerts.quiet_tz', 'Europe/London');
        $this->assertSame('2026-12-09 07:00', Notifier::sendAt($at)->setTimezone('Europe/London')->format('Y-m-d H:i'));
    }

    public function test_quiet_hours_within_one_day_and_none_at_all()
    {
        \Option::set('filealerts.quiet_start', '12:00');
        \Option::set('filealerts.quiet_end', '13:00');
        $this->assertSame('2026-12-08 13:00', $this->sendAtLocal('2026-12-08 12:30'));
        $this->assertNull($this->sendAtLocal('2026-12-08 21:00'));
        \Option::set('filealerts.quiet_end', '12:00');
        $this->assertNull($this->sendAtLocal('2026-12-08 12:30'), 'same start and end: no quiet hours');
    }

    public function test_alert_at_night_queues_a_held_email_and_an_immediate_bell()
    {
        $this->clockAt('2026-12-08 22:15');
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        $job = $this->emails()[0];
        $this->assertNotNull($job->delay);
        $this->assertSame('2026-12-09 07:00', Carbon::instance($job->delay)->setTimezone(self::TZ)->format('Y-m-d H:i'));
        $bell = $this->bellJobs($this->ann);
        $this->assertCount(1, $bell);
        $this->assertNull($bell[0]->delay, 'the bell is never held');
    }

    public function test_daytime_alert_email_is_not_delayed()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        $this->assertNull($this->emails()[0]->delay);
    }
}

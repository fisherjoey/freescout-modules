<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Carbon\Carbon;
use Modules\FileAlerts\Http\Controllers\AlertsController;
use Modules\FileAlerts\Services\Clock;
use Modules\FileAlerts\Services\Digest;
use Modules\FileAlerts\Services\Notifier;
use Modules\FileAlerts\Tests\TestCase;

/** The "Last run" panel: one correct sentence per reason, and the time in the instance time zone. */
class LastRunPanelTest extends TestCase
{
    private $mb;
    private $prep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->prep = $this->stage('Prep', 'pool');
    }

    private function owner($name)
    {
        $u = $this->withEmails($this->agent([$this->mb], $name));
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $u, 'due' => '2026-12-01']);
        return $u;
    }

    private function lines()
    {
        $d = Digest::describe(Digest::lastRun('scheduled')->stats);
        return [$d['sent'], $d['skipped']];
    }

    const OPTED_OUT = 'Daily lists shown in the bell only, because the person turned the email off: ';
    const NO_MAILBOX = 'Daily lists shown in the bell only, because no mailbox has outgoing email set up: ';

    public function test_opted_out_is_reported_as_opted_out()
    {
        $ann = $this->owner('Ann');
        $this->unsubscribe($ann, Notifier::EVENT_DIGEST);
        Digest::runScheduled();
        [$sent] = $this->lines();
        $this->assertSame([self::OPTED_OUT . '1'], $sent);
    }

    public function test_no_sending_mailbox_is_reported_as_that_and_not_as_opted_out()
    {
        for ($i = 0; $i < 5; $i++) {
            $this->owner('P' . $i);
        }
        \DB::table('mailboxes')->update(['out_server' => null]);
        Digest::runScheduled();
        [$sent] = $this->lines();
        $this->assertSame([self::NO_MAILBOX . '5'], $sent);
        $this->assertStringNotContainsString('turned the email off', implode(' ', $sent));
    }

    public function test_weekly_summary_without_a_mailbox_has_its_own_line()
    {
        $this->admin('Boss');
        $this->file($this->prep, ['mailbox' => $this->mb, 'due' => '2026-12-01']);
        \DB::table('mailboxes')->update(['out_server' => null]);
        $this->clockAt('2026-12-07 07:30');
        Digest::runScheduled();
        [, $skipped] = $this->lines();
        $this->assertContains('Admins not sent the weekly summary because no mailbox has outgoing email set up: 1', $skipped);
    }

    public function test_quiet_hours_are_reported()
    {
        $this->owner('Ann');
        $this->clockAt('2026-12-08 21:30');
        Digest::runScheduled();
        [$sent] = $this->lines();
        $this->assertSame(['Daily lists sent by email and shown in the bell: 1', 'Emails waiting for the quiet hours to end: 1'], $sent);
    }

    public function test_daily_limit_is_reported()
    {
        \Option::set('filealerts.daily_cap', '1');
        $this->owner('Ann');
        $this->owner('Bo');
        Digest::runScheduled();
        [$sent] = $this->lines();
        $this->assertSame(['Daily lists sent by email and shown in the bell: 2', 'Emails moved to a later day because the mailbox reached its daily limit: 1'], $sent);
    }

    public function test_nothing_to_report_is_reported()
    {
        $this->agent([$this->mb], 'Idle');
        $this->agent([$this->mb], 'Idle2');
        Digest::runScheduled();
        [$sent, $skipped] = $this->lines();
        $this->assertSame([], $sent);
        $this->assertSame(['People with nothing late, due soon or stuck: 2'], $skipped);
    }

    public function test_mixed_run_lists_each_reason_once_with_its_own_count()
    {
        \Option::set('filealerts.daily_cap', '1');
        $ann = $this->owner('Ann');
        $this->unsubscribe($ann, Notifier::EVENT_DIGEST); // bell only, by choice
        $this->owner('Bo');                                 // emailed
        $this->owner('Cy');                                 // emailed, but over the limit
        $this->agent([$this->mb], 'Idle');                  // nothing
        Digest::runScheduled();
        [$sent, $skipped] = $this->lines();
        $this->assertSame([
            'Daily lists sent by email and shown in the bell: 2',
            self::OPTED_OUT . '1',
            'Emails moved to a later day because the mailbox reached its daily limit: 1',
        ], $sent);
        $this->assertSame(['People with nothing late, due soon or stuck: 1'], $skipped);
        $run = Digest::lastRun('scheduled');
        $this->assertSame(3, (int) $run->sent);
        $this->assertSame(1, (int) $run->skipped);
    }

    // Time shown on the panel.

    private function page()
    {
        \Auth::login($this->admin('Boss'));
        $this->bindRequest(\Illuminate\Http\Request::create('/file-alerts', 'GET'), 'filealerts.settings');
        return app(AlertsController::class)->index()->render();
    }

    public function test_run_time_is_the_edmonton_wall_clock_time()
    {
        $this->assertSame('America/Edmonton', config('app.timezone'));
        $this->clockAt('2026-12-07 19:31');
        Digest::runScheduled();
        $this->assertSame('2026-12-07 19:31:00', Digest::lastRun('scheduled')->started_at);
        $this->assertStringContainsString('Dec 7, 2026 19:31 (America/Edmonton)', $this->page());
        $this->assertSame('Dec 7, 2026 19:31', Clock::display('2026-12-07 19:31:00'));
    }

    public function test_run_time_with_the_instance_in_utc()
    {
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');
        Clock::freeze(Carbon::parse('2026-12-08 02:31', 'UTC'));
        Digest::runScheduled();
        $this->assertSame('2026-12-08 02:31:00', Digest::lastRun('scheduled')->started_at);
        $this->assertStringContainsString('Dec 8, 2026 02:31 (UTC)', $this->page());
    }

    public function test_test_run_time_uses_the_same_rule()
    {
        $this->clockAt('2026-12-07 19:31');
        Digest::runTest($this->admin('Other'));
        $this->assertStringContainsString('Last test: Dec 7, 2026 19:31 (America/Edmonton).', $this->page());
    }
}

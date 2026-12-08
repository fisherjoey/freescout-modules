<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Carbon\Carbon;
use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Services\Digest;
use Modules\FileAlerts\Services\Notifier;
use Modules\FileAlerts\Services\PoolAlerts;
use Modules\FileAlerts\Services\Settings;
use Modules\FileAlerts\Tests\TestCase;

/**
 * Every alert email goes through one mailbox's outgoing settings (the live
 * install cannot use FreeScout's system mail settings), with a daily cap.
 */
class SendingMailboxTest extends TestCase
{
    private $mb;
    private $ann;
    private $prep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox(); // no outgoing settings
        $this->ann = $this->withEmails($this->agent([$this->mb], 'Ann'));
        $this->prep = $this->stage('Prep', 'pool');
    }

    private function noSendingMailbox()
    {
        \DB::table('mailboxes')->update(['out_server' => null]);
    }

    public function test_default_is_the_first_mailbox_with_outgoing_email()
    {
        $later = $this->sendingMailbox('Later');
        $this->assertSame($this->sender->id, Settings::sendingMailbox()->id);
        $this->assertSame([$this->sender->id, $later->id], Settings::sendingMailboxes()->pluck('id')->all());
        $this->assertNotContains($this->mb->id, Settings::sendingMailboxes()->pluck('id')->all());
    }

    public function test_the_chosen_mailbox_is_used()
    {
        $chosen = $this->sendingMailbox('Chosen');
        \Option::set('filealerts.mailbox_id', (string) $chosen->id);
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        $this->assertSame($chosen->id, $this->emails()[0]->mailbox_id);
    }

    public function test_a_chosen_mailbox_that_lost_its_outgoing_settings_falls_back_to_the_default()
    {
        $chosen = $this->sendingMailbox('Chosen');
        \Option::set('filealerts.mailbox_id', (string) $chosen->id);
        \DB::table('mailboxes')->where('id', $chosen->id)->update(['out_server' => '']);
        $this->assertSame($this->sender->id, Settings::sendingMailbox()->id);
    }

    public function test_email_goes_through_the_mailbox_settings_never_the_system_ones()
    {
        // System settings point somewhere else; they must not be used.
        \App\Option::set('mail_driver', 'smtp');
        \App\Option::set('mail_host', 'system-smtp.example.test');
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        $sent = $this->capture(function () {
            foreach ($this->emails() as $job) {
                $job->handle();
                $this->assertSame('smtp', config('mail.driver'));
                $this->assertSame($this->sender->out_server, config('mail.host'));
            }
        });
        $this->assertCount(1, $sent);
        $this->assertSame([$this->sender->email => $this->sender->name], $sent[0]->getFrom());
        $this->assertSame([$this->ann->email => $this->ann->getFullName()], $sent[0]->getTo());
    }

    public function test_daily_list_and_weekly_summary_also_come_from_the_mailbox()
    {
        $boss = $this->admin('Boss');
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => '2026-12-01']);
        $this->clockAt('2026-12-07 07:30'); // Monday
        Digest::runScheduled();
        $kinds = array_map(function ($j) {
            return $j->kind;
        }, $this->emails());
        $this->assertContains(SendAlertEmail::DIGEST, $kinds);
        $this->assertContains(SendAlertEmail::WEEKLY, $kinds);
        $sent = $this->deliverEmails();
        $this->assertCount(2, $sent);
        foreach ($sent as $m) {
            $this->assertSame([$this->sender->email => $this->sender->name], $m->getFrom());
            $this->assertSame($this->sender->out_server, config('mail.host'));
        }
    }

    public function test_no_mailbox_configured_means_no_email_but_the_bell_still_shows()
    {
        $this->noSendingMailbox();
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        $this->assertSame([$this->ann->id], PoolAlerts::fileEntered($file, $this->prep));
        $this->assertSame([], $this->emails());
        $this->assertCount(1, $this->bell($this->ann));
    }

    public function test_digest_without_a_mailbox_records_why_and_keeps_the_bell()
    {
        $this->noSendingMailbox();
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => '2026-12-01']);
        $stats = Digest::runScheduled();
        $this->assertSame([], $this->emails());
        $this->assertSame(1, $stats['no_mailbox']);
        $this->assertSame(1, $stats['daily_bell_no_mailbox']);
        $this->assertSame(0, $stats['daily_bell_only']);
        $this->assertCount(1, $this->bellJobs($this->ann));
        $run = Digest::lastRun('scheduled');
        $this->assertSame(1, $run->stats['no_mailbox']);
        $this->assertSame(['Daily lists shown in the bell only, because no mailbox has outgoing email set up: 1'], Digest::describe($run->stats)['sent']);
    }

    public function test_weekly_summary_without_a_mailbox_is_not_used_up()
    {
        $this->admin('Boss');
        $this->noSendingMailbox();
        $this->file($this->prep, ['mailbox' => $this->mb, 'due' => '2026-12-01']);
        $this->clockAt('2026-12-07 07:30');
        Digest::runScheduled();
        $this->assertSame(0, \DB::table('fa_digests')->where('kind', 'weekly')->count());
    }

    public function test_queued_email_is_skipped_if_the_mailbox_lost_its_settings_before_sending()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        \DB::table('mailboxes')->where('id', $this->sender->id)->update(['out_server' => null]);
        $this->assertSame([], $this->deliverEmails());
    }

    public function test_test_digest_says_so_when_no_mailbox_can_send()
    {
        $admin = $this->admin('Boss');
        $this->noSendingMailbox();
        $stats = Digest::runTest($admin);
        $this->assertSame([], $this->emails());
        $this->assertGreaterThanOrEqual(1, $stats['no_mailbox']);
    }

    public function test_daily_cap_holds_extra_emails_until_the_next_morning()
    {
        \Option::set('filealerts.daily_cap', '2');
        for ($i = 0; $i < 3; $i++) {
            $file = $this->file($this->prep, ['mailbox' => $this->mb]);
            PoolAlerts::fileEntered($file, $this->prep);
        }
        $jobs = $this->emails();
        $this->assertCount(3, $jobs);
        $this->assertNull($jobs[0]->delay);
        $this->assertNull($jobs[1]->delay);
        $this->assertSame('2026-12-09 07:00', Carbon::instance($jobs[2]->delay)->setTimezone(self::TZ)->format('Y-m-d H:i'));
        $this->assertCount(3, $this->bellJobs($this->ann), 'the bell is never held');
        $this->assertSame(2, (int) \DB::table('fa_mail_counts')->where('day', '2026-12-08')->value('sent'));
        $this->assertSame(1, (int) \DB::table('fa_mail_counts')->where('day', '2026-12-09')->value('sent'));
    }

    public function test_cap_is_per_mailbox()
    {
        \Option::set('filealerts.daily_cap', '1');
        $now = \Modules\FileAlerts\Services\Clock::now();
        $this->assertSame($now->getTimestamp(), Notifier::reserve($this->sender->id, $now)->getTimestamp());
        $this->assertGreaterThan($now->getTimestamp(), Notifier::reserve($this->sender->id, $now)->getTimestamp());
        $other = $this->sendingMailbox('Other');
        $this->assertSame($now->getTimestamp(), Notifier::reserve($other->id, $now)->getTimestamp());
    }

    public function test_digest_records_emails_held_by_the_cap()
    {
        \Option::set('filealerts.daily_cap', '1');
        $bo = $this->withEmails($this->agent([$this->mb], 'Bo'));
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => '2026-12-01']);
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $bo, 'due' => '2026-12-01']);
        $stats = Digest::runScheduled();
        $this->assertSame(2, $stats['daily_email']);
        $this->assertSame(1, $stats['held']);
        $this->assertStringContainsString('reached its daily limit: 1', implode(' ', Digest::describe($stats)['sent']));
    }

    public function test_settings_save_checks_the_mailbox_and_the_cap()
    {
        $base = ['default_days' => '5', 'quiet_start' => '20:00', 'quiet_end' => '07:00', 'quiet_tz' => 'America/Edmonton'];
        $this->assertNotEmpty(Settings::save($base + ['daily_cap' => '0']));
        $this->assertNotEmpty(Settings::save($base + ['daily_cap' => '100', 'mailbox_id' => (string) $this->mb->id]), 'no outgoing settings');
        $this->assertNotEmpty(Settings::save($base + ['daily_cap' => '100', 'mailbox_id' => 'x']));
        $other = $this->sendingMailbox('Other');
        $this->assertSame([], Settings::save($base + ['daily_cap' => '250', 'mailbox_id' => (string) $other->id]));
        $this->assertSame(250, Settings::dailyCap());
        $this->assertSame($other->id, Settings::sendingMailbox()->id);
    }

    public function test_admin_page_shows_the_mailbox_choice_or_says_none_can_send()
    {
        \Auth::login($this->admin());
        $render = function () {
            $this->bindRequest(\Illuminate\Http\Request::create('/file-alerts', 'GET'), 'filealerts.settings');
            return app(\Modules\FileAlerts\Http\Controllers\AlertsController::class)->index()->render();
        };
        $html = $render();
        $this->assertStringContainsString('id="fa-mailbox"', $html);
        $this->assertMatchesRegularExpression('/<option value="' . $this->sender->id . '"\s+selected/', $html);
        $this->assertStringNotContainsString('value="' . $this->mb->id . '"', substr($html, strpos($html, 'id="fa-mailbox"'), 600));
        $this->noSendingMailbox();
        $html = $render();
        $this->assertStringContainsString('id="fa-no-mailbox"', $html);
        $this->assertStringNotContainsString('id="fa-mailbox"', $html);
    }
}

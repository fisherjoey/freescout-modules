<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Mail\AlertMail;
use Modules\FileAlerts\Services\Digest;
use Modules\FileAlerts\Services\Notifier;
use Modules\FileAlerts\Services\PoolAlerts;
use Modules\FileAlerts\Tests\TestCase;

/** What people see: the emails and the bell, with hostile names escaped. */
class RenderTest extends TestCase
{
    const EVIL = '<img src=x onerror=alert(1)> Pat & [Co](http://evil.test) :stage';

    private $mb;
    private $ann;
    private $prep;
    private $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->ann = $this->withEmails($this->agent([$this->mb], 'Ann'));
        $this->prep = $this->stage('<b>Prep</b>', 'pool');
        $this->customer = \App\Customer::create('evil@example.test', ['first_name' => 'Pat', 'last_name' => '']);
        // Core cleans names typed into its forms; a name can still arrive raw (import, API, another module).
        \DB::table('customers')->where('id', $this->customer->id)->update(['first_name' => self::EVIL]);
        $this->customer = \App\Customer::find($this->customer->id);
    }

    private function html(\Swift_Message $m)
    {
        return $m->getBody();
    }

    private function text(\Swift_Message $m)
    {
        foreach ($m->getChildren() as $child) {
            if ($child->getContentType() === 'text/plain') {
                return $child->getBody();
            }
        }
        return '';
    }

    public function test_pool_email_is_escaped_and_links_to_the_file()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb, 'customer' => $this->customer, 'label' => '<i>2026</i>']);
        PoolAlerts::fileEntered($file, $this->prep);
        $sent = $this->deliverEmails();
        $this->assertCount(1, $sent);
        $m = $sent[0];
        $this->assertSame('A file is ready for you: ' . self::EVIL . ', <b>Prep</b>', $m->getSubject(), 'placeholders are filled once');
        $html = $this->html($m);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt; Pat &amp; [Co](http://evil.test) :stage', $html);
        $this->assertStringContainsString('&lt;b&gt;Prep&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;i&gt;2026&lt;/i&gt;', $html);
        $this->assertStringContainsString('/conversation/', $html);
        $this->assertStringContainsString('Open the file', $html);
        $this->assertStringContainsString('Notifications page', $html);
        $this->assertStringContainsString('A file is ready for you', $this->text($m));
        $this->assertSame([$this->ann->email => $this->ann->getFullName()], $m->getTo());
        $this->assertStringNotContainsString("\u{2014}", $html);
        $this->assertStringNotContainsString("\u{2013}", $html);
    }

    public function test_send_is_written_to_cores_send_log()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        $this->deliverEmails();
        $log = \App\SendLog::where('email', $this->ann->email)->first();
        $this->assertNotNull($log);
        $this->assertSame(\App\SendLog::MAIL_TYPE_USER_NOTIFICATION, (int) $log->mail_type);
        $this->assertSame((int) $this->ann->id, (int) $log->user_id);
        $this->assertNull($log->customer_id);
    }

    public function test_emails_only_ever_go_to_staff()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb, 'customer' => $this->customer, 'owner' => $this->ann, 'due' => '2026-12-01']);
        $this->admin('Boss');
        $this->clockAt('2026-12-07 08:00');
        Digest::runScheduled();
        $sent = $this->deliverEmails();
        $this->assertNotEmpty($sent);
        $staff = \App\User::pluck('email')->all();
        foreach ($sent as $m) {
            foreach (array_keys($m->getTo()) as $to) {
                $this->assertContains($to, $staff);
                $this->assertNotSame('evil@example.test', $to);
            }
        }
    }

    public function test_daily_email_lists_files_escaped_with_and_more()
    {
        for ($i = 0; $i < 27; $i++) {
            $this->file($this->prep, ['mailbox' => $this->mb, 'customer' => $this->customer, 'owner' => $this->ann, 'due' => '2026-12-01']);
        }
        Digest::runScheduled();
        $m = $this->deliverEmails()[0];
        $html = $this->html($m);
        $this->assertSame('Your files today: 27 need attention', $m->getSubject());
        $this->assertStringContainsString('And 2 more on the Files board.', $html);
        $this->assertStringContainsString('Late by 7 days', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertSame(25, substr_count($html, '&lt;img src=x'));
        $this->assertStringContainsString('client-files?mine=1', $html);
        $this->assertStringContainsString('And 2 more on the Files board.', $this->text($m));
    }

    public function test_weekly_email_renders_tables()
    {
        $this->admin('Boss');
        $this->file($this->prep, ['mailbox' => $this->mb, 'customer' => $this->customer, 'due' => '2026-12-01']);
        $this->clockAt('2026-12-07 07:30');
        Digest::runScheduled();
        $jobs = $this->emails(SendAlertEmail::WEEKLY);
        $sent = $this->capture(function () use ($jobs) {
            $jobs[0]->handle();
        });
        $html = $this->html($sent[0]);
        $this->assertSame('Weekly file summary: 1 late, 0 due soon, 0 stuck', $sent[0]->getSubject());
        $this->assertStringContainsString('By stage', $html);
        $this->assertStringContainsString('By owner', $html);
        $this->assertStringContainsString('Unassigned', $html);
        $this->assertStringContainsString('The 1 most urgent files', $html);
        $this->assertStringNotContainsString('<b>Prep</b>', $html);
    }

    public function test_test_digest_email_says_it_is_a_test_even_when_empty()
    {
        $boss = $this->admin('Boss');
        $mail = new AlertMail('digest', ['test' => true, 'counts' => ['late' => 0, 'due_soon' => 0, 'stuck' => 0], 'total' => 0, 'items' => [], 'more' => 0, 'board_url' => 'http://x.test/client-files?mine=1'], $boss);
        $html = $mail->render();
        $this->assertStringContainsString('This is a test', $html);
        $this->assertStringContainsString('You have no late, due soon or stuck files today.', $html);
        $this->assertSame('Test: Your files today: 0 need attention', $mail->subjectLine());
    }

    public function test_bell_shows_the_alert_wording_escaped()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb, 'customer' => $this->customer]);
        PoolAlerts::fileEntered($file, $this->prep);
        $this->bell($this->ann);
        $info = $this->ann->getWebsiteNotificationsInfo(false);
        $this->assertCount(1, $info['data']);
        $html = view('users/partials/web_notifications', ['web_notifications_info_data' => $info['data']])->render();
        $this->assertStringContainsString('A file is ready for you: &lt;img src=x onerror=alert(1)&gt; Pat &amp; [Co](http://evil.test) :stage, &lt;b&gt;Prep&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
    }

    public function test_bell_header_leaves_core_notifications_alone()
    {
        $this->assertSame('core text', \Eventy::filter('web_notification.header', 'core text', ['data' => []]));
        $this->assertSame('core text', \Eventy::filter('web_notification.header', 'core text', ['data' => ['filealerts' => ['type' => 'other']]]));
        $this->assertSame('<strong>Your files today: 2 late, 1 due soon, 0 stuck</strong>',
            Notifier::header(['data' => ['filealerts' => ['type' => 'digest', 'late' => 2, 'due_soon' => 1, 'stuck' => 0]]]));
    }

    public function test_bell_is_hidden_from_someone_who_lost_access()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        $this->bell($this->ann);
        $this->mb->users()->detach($this->ann->id);
        $this->assertCount(0, \App\User::find($this->ann->id)->getWebsiteNotificationsInfo(false)['data']);
    }
}

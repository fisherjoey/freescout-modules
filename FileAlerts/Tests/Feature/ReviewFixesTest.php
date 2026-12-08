<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Carbon\Carbon;
use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Services\Bridge;
use Modules\FileAlerts\Services\Digest;
use Modules\FileAlerts\Services\Notifier;
use Modules\FileAlerts\Services\PoolAlerts;
use Modules\FileAlerts\Services\ReplyGuard;
use Modules\FileAlerts\Tests\TestCase;

/**
 * Fixes from the fourth review: the cap counts the day an email leaves (M3),
 * replies to alert emails never become customer conversations (M4), nothing
 * runs while Client files is disabled (L1), and a held daily list is
 * re-scoped when it finally goes (L2).
 */
class ReviewFixesTest extends TestCase
{
    private $mb;
    private $ann;
    private $prep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->ann = $this->withEmails($this->agent([$this->mb], 'Ann'));
        $this->prep = $this->stage('Prep', 'pool');
    }

    private function leaves($job)
    {
        return $job->delay ? Carbon::instance($job->delay)->setTimezone(self::TZ)->format('Y-m-d H:i') : 'now';
    }

    // M3: the daily cap.

    public function test_cap_counts_a_quiet_hours_email_on_the_day_it_leaves()
    {
        \Option::set('filealerts.daily_cap', '1');
        $this->clockAt('2026-12-08 21:00'); // quiet hours: leaves Dec 9 07:00
        $this->assertSame(Notifier::QUEUED, Notifier::email(SendAlertEmail::POOL, $this->ann, ['file_id' => 1]));
        $this->clockAt('2026-12-09 08:00');
        $this->assertSame(Notifier::HELD, Notifier::email(SendAlertEmail::POOL, $this->ann, ['file_id' => 1]), 'cap 1: the Dec 9 slot is taken');
        $jobs = $this->emails();
        $this->assertSame('2026-12-09 07:00', $this->leaves($jobs[0]));
        $this->assertSame('2026-12-10 07:00', $this->leaves($jobs[1]));
        $this->assertSame(0, (int) \DB::table('fa_mail_counts')->where('day', '2026-12-08')->value('sent'));
        $this->assertSame(1, (int) \DB::table('fa_mail_counts')->where('day', '2026-12-09')->value('sent'));
        $this->assertSame(1, (int) \DB::table('fa_mail_counts')->where('day', '2026-12-10')->value('sent'));
    }

    public function test_two_reservations_at_the_limit_never_share_a_day()
    {
        \Option::set('filealerts.daily_cap', '1');
        $start = \Modules\FileAlerts\Services\Clock::now();
        $first = Notifier::reserve($this->sender->id, $start);
        $second = Notifier::reserve($this->sender->id, $start);
        $this->assertSame($start->getTimestamp(), $first->getTimestamp());
        $this->assertSame('2026-12-09 07:00', $second->copy()->setTimezone(self::TZ)->format('Y-m-d H:i'));
        // The count is never above the cap on any day.
        $this->assertSame(0, \DB::table('fa_mail_counts')->where('sent', '>', 1)->count());
    }

    public function test_cap_rolls_over_several_full_days()
    {
        \Option::set('filealerts.daily_cap', '1');
        \DB::table('fa_mail_counts')->insert([
            ['mailbox_id' => $this->sender->id, 'day' => '2026-12-08', 'sent' => 1],
            ['mailbox_id' => $this->sender->id, 'day' => '2026-12-09', 'sent' => 1],
        ]);
        Notifier::email(SendAlertEmail::POOL, $this->ann, ['file_id' => 1]);
        $this->assertSame('2026-12-10 07:00', $this->leaves($this->emails()[0]));
    }

    public function test_daytime_email_under_the_cap_goes_now_and_counts_today()
    {
        $this->assertSame(Notifier::QUEUED, Notifier::email(SendAlertEmail::POOL, $this->ann, ['file_id' => 1]));
        $this->assertSame('now', $this->leaves($this->emails()[0]));
        $this->assertSame(1, (int) \DB::table('fa_mail_counts')->where('day', '2026-12-08')->value('sent'));
    }

    // M4: replies to alert emails.

    private function sentPoolAlert()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $this->prep);
        return $this->deliverEmails()[0];
    }

    public function test_alert_emails_carry_auto_headers_and_a_reply_to_the_reader()
    {
        $m = $this->sentPoolAlert();
        $h = $m->getHeaders();
        $this->assertSame('auto-generated', $h->get('Auto-Submitted')->getFieldBody());
        $this->assertSame('All', $h->get('X-Auto-Response-Suppress')->getFieldBody());
        $this->assertSame([$this->ann->email => $this->ann->getFullName()], $m->getReplyTo());
        $this->assertTrue(ReplyGuard::isOurs($m->getId()), 'signed File alerts Message-ID: ' . $m->getId());
        $this->assertStringContainsString('Replies are not read', $m->getBody());
    }

    /**
     * A staff reply that reaches the mailbox anyway (reply all, or a client
     * that ignores Reply-To), run through core's own order of steps in
     * FetchEmails::processMessage: data_to_save, then should_save_thread, and
     * only then saveCustomerThread.
     */
    private function receiveReply($in_reply_to, $references = null, $body = '<p>on it</p>')
    {
        $message = new class($in_reply_to, $references ?? '<' . $in_reply_to . '>') {
            private $irt;
            private $refs;

            public function __construct($irt, $refs)
            {
                $this->irt = $irt;
                $this->refs = $refs;
            }

            public function getInReplyTo()
            {
                return '<' . $this->irt . '>';
            }

            public function getReferences()
            {
                return $this->refs;
            }

            public function getHeader()
            {
                return "In-Reply-To: <{$this->irt}>\r\nReferences: {$this->refs}\r\n";
            }
        };
        $message_id = uniqid('staff-reply-', true) . '@example.test';
        $data = \Eventy::filter('fetch_emails.data_to_save', [
            'mailbox' => $this->sender, 'message_id' => $message_id, 'prev_thread' => null,
            'from' => $this->ann->email, 'to' => [$this->sender->email], 'cc' => [], 'bcc' => [],
            'subject' => 'Re: A file is ready for you', 'body' => $body, 'attachments' => [],
            'message' => $message, 'is_bounce' => false, 'message_from_customer' => true, 'user' => null, 'date' => now(),
        ]);
        if (\Eventy::filter('fetch_emails.should_save_thread', true, $data) === false) {
            return null;
        }
        $fetch = new \App\Console\Commands\FetchEmails();
        $fetch->saveCustomerThread($data['mailbox'], $data['message_id'], $data['prev_thread'], $data['from'], $data['to'], $data['cc'],
            $data['bcc'], $data['subject'], $data['body'], $data['attachments'], $message->getHeader(), $data['date'], false);
        return \App\Thread::where('message_id', $message_id)->first();
    }

    public function test_reply_to_an_alert_does_not_become_a_customer_conversation()
    {
        $m = $this->sentPoolAlert();
        $before = \App\Conversation::where('mailbox_id', $this->sender->id)->count();
        $this->assertNull($this->receiveReply($m->getId()));
        $this->assertSame($before, \App\Conversation::where('mailbox_id', $this->sender->id)->count());
    }

    public function test_reply_found_through_references_or_the_quoted_reference_is_also_dropped()
    {
        $m = $this->sentPoolAlert();
        $this->assertNull($this->receiveReply('other@example.test', '<other@example.test> <' . $m->getId() . '>'));
        $token = substr($m->getId(), 0, strpos($m->getId(), '@'));
        $this->assertNull($this->receiveReply('other2@example.test', '<other2@example.test>', '<p>on it</p><blockquote>Reference: ' . $token . '</blockquote>'));
    }

    public function test_forged_or_ordinary_emails_still_arrive()
    {
        $this->assertNotNull($this->receiveReply('filealerts-' . $this->ann->id . '-abcd1234-0000000000000000@example.test'), 'a forged reference is not trusted');
        $this->assertNotNull($this->receiveReply('someone-else@example.test'), 'normal customer mail is untouched');
    }

    // L1: Client files disabled.

    public function test_nothing_runs_while_client_files_is_disabled()
    {
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => '2026-12-01']);
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        $this->assertTrue(Bridge::ready());
        // Core's own flag, as Manage > Modules > Deactivate sets it.
        \App\Module::setActive('clientfiles', false);
        \App\Module::clearModulesCache();
        try {
            $this->assertFalse(Bridge::ready());
            $this->assertSame([], PoolAlerts::fileEntered($file, $this->prep));
            $stats = Digest::runScheduled();
            $this->assertSame(['no_client_files'], $stats['notes']);
            $this->assertSame([], $this->emails());
        } finally {
            \App\Module::setActive('clientfiles', true);
            \App\Module::clearModulesCache();
        }
        $this->assertTrue(Bridge::ready());
    }

    // L2: a held daily list is re-scoped when it goes.

    public function test_held_daily_list_drops_files_the_person_can_no_longer_open()
    {
        $other = $this->makeMailbox();
        $this->ann->mailboxes()->attach($other->id);
        $keep = $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => '2026-12-01']);
        $lose = $this->file($this->prep, ['mailbox' => $other, 'owner' => $this->ann, 'due' => '2026-11-20']);
        Digest::runScheduled();
        $this->assertSame(2, $this->emails(SendAlertEmail::DIGEST)[0]->payload['total']);
        $this->ann->mailboxes()->detach($other->id);
        $sent = $this->deliverEmails();
        $this->assertCount(1, $sent);
        $html = $sent[0]->getBody();
        $this->assertSame(1, substr_count($html, '/conversation/'));
        $this->assertSame('Your files today: 1 needs attention', $sent[0]->getSubject());
    }

    public function test_held_daily_list_is_dropped_when_nothing_is_left()
    {
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => '2026-12-01']);
        Digest::runScheduled();
        $this->mb->users()->detach($this->ann->id);
        $this->assertSame([], $this->deliverEmails());
    }
}

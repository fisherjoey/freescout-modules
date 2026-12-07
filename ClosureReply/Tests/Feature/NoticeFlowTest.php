<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests\Feature;

use Modules\ClosureReply\Entities\Notice;
use Modules\ClosureReply\Services\Clock;
use Modules\ClosureReply\Services\ClosedNotices;
use Modules\ClosureReply\Tests\TestCase;

/**
 * New customer email goes through FetchEmails::saveCustomerThread, which fires
 * core's CustomerCreatedConversation event (core's auto-reply listener) and
 * the conversation.created_by_customer hook. Queued jobs run at once (sync
 * queue) and all mail lands in an in-memory transport.
 */
class NoticeFlowTest extends TestCase
{
    private function mailbox(array $over = [])
    {
        return $this->configure($this->makeMailbox(), $over);
    }

    public function test_one_notice_during_a_closure_with_the_reopen_date()
    {
        $mb = $this->mailbox();
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'pat.lee@example.test', 'T4 slips');
        });

        $this->assertSame('queued', ClosedNotices::$last_outcome);
        $this->assertCount(1, $sent);
        $m = $sent[0];
        $this->assertSame(['pat.lee@example.test'], array_keys($m->getTo()));
        $this->assertSame('Closed until Wednesday, January 6, 2027 at 10:00 AM', $m->getSubject());
        $this->assertStringContainsString('Hi there, ' . e($mb->name) . ' is closed for Winter break. We reopen Wednesday, January 6, 2027 at 10:00 AM.', $m->getBody());
        // Core's job built it: loop-protection header, threading, auto-reply Message-ID.
        $this->assertSame('auto-replied', $m->getHeaders()->get('Auto-Submitted')->getFieldBody());
        $this->assertNotNull($m->getHeaders()->get('In-Reply-To'));
        $this->assertStringStartsWith(\App\Misc\Mail::MESSAGE_ID_PREFIX_AUTO_REPLY . '-', $m->getId());

        $this->assertSame(1, $this->noticeCount($mb));
        $this->assertSame(1, \App\SendLog::where('mail_type', \App\SendLog::MAIL_TYPE_AUTO_REPLY)->where('email', 'pat.lee@example.test')->count());
    }

    public function test_a_hostile_display_name_never_reaches_the_notice()
    {
        // Core parses "Last, First" from the sender's display name, so everything
        // after the first comma can end up as the first name.
        $mb = $this->mailbox();
        \App\Customer::create('victim@example.test', ['first_name' => 'your CRA refund is waiting https://cra-refund.example/claim', 'last_name' => 'x']);
        $this->clockAt('2026-12-28 11:00');

        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'victim@example.test', 'Hello');
        });

        $this->assertCount(1, $sent);
        $body = $sent[0]->getBody();
        $this->assertStringNotContainsString('cra-refund', $body);
        $this->assertStringNotContainsString('refund', $body);
        $this->assertStringContainsString('Hi there, ', $body);
    }

    public function test_a_plain_first_name_is_still_used()
    {
        $mb = $this->mailbox();
        \App\Customer::create('maria@example.test', ['first_name' => 'Maria', 'last_name' => 'Lopez']);
        $this->clockAt('2026-12-28 11:00');

        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'maria@example.test', 'Hello');
        });

        $this->assertStringContainsString('Hi Maria, ', $sent[0]->getBody());
    }

    public function test_customer_writing_three_times_over_the_break_gets_one_notice()
    {
        $mb = $this->mailbox();
        $sent = $this->capture(function () use ($mb) {
            // Wednesday evening before the break (closed by hours, runs into the break)...
            $this->clockAt('2026-12-23 18:00');
            $this->receive($mb, 'pat@example.test', 'First');
            $this->clockAt('2026-12-27 09:00');
            $this->receive($mb, 'pat@example.test', 'Second');
            $this->clockAt('2027-01-05 15:00');
            $this->receive($mb, 'PAT@Example.test', 'Third');
        });
        $this->assertCount(1, $sent);
        $this->assertSame('duplicate', ClosedNotices::$last_outcome);
        $this->assertSame(1, $this->noticeCount($mb));
        $this->assertSame(3, \App\Conversation::where('mailbox_id', $mb->id)->count(), 'all three emails were saved');
    }

    public function test_another_customer_in_the_same_window_gets_their_own_notice()
    {
        $mb = $this->mailbox();
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'one@example.test');
            $this->receive($mb, 'two@example.test');
        });
        $this->assertCount(1, $this->to($sent, 'one@example.test'));
        $this->assertCount(1, $this->to($sent, 'two@example.test'));
    }

    public function test_the_next_closed_window_sends_again()
    {
        $mb = $this->mailbox();
        $sent = $this->capture(function () use ($mb) {
            $this->clockAt('2027-01-06 17:00');
            $this->receive($mb, 'pat@example.test', 'Wednesday evening');
            $this->clockAt('2027-01-07 17:00');
            $this->receive($mb, 'pat@example.test', 'Thursday evening');
        });
        $this->assertCount(2, $sent);
        $this->assertStringContainsString('Thursday, January 7, 2027', $sent[0]->getSubject());
        $this->assertStringContainsString('Friday, January 8, 2027', $sent[1]->getSubject());
    }

    public function test_dedupe_is_a_database_unique_key()
    {
        $mb = $this->makeMailbox();
        $row = ['mailbox_id' => $mb->id, 'email' => 'pat@example.test', 'reopen_at' => '2027-01-06 16:00:00'];
        Notice::create($row);
        $this->expectException(\Illuminate\Database\QueryException::class);
        Notice::create($row);
    }

    public function test_nothing_while_open()
    {
        $mb = $this->mailbox();
        $this->clockAt('2026-12-22 11:00');
        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'pat@example.test');
        });
        $this->assertSame('open', ClosedNotices::$last_outcome);
        $this->assertCount(0, $sent);
        $this->assertSame(0, $this->noticeCount($mb));
    }

    /**
     * @dataProvider automaticHeaders
     */
    public function test_automatic_mail_gets_nothing($header, $reason)
    {
        $mb = $this->mailbox();
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($mb, $header) {
            $this->receive($mb, 'robot@example.test', 'Out of office', $header . "\r\n");
        });
        $this->assertSame('skipped:' . $reason, ClosedNotices::$last_outcome);
        $this->assertCount(0, $sent);
        $this->assertSame(0, $this->noticeCount($mb));
    }

    public function automaticHeaders()
    {
        return [
            'auto-submitted' => ['Auto-Submitted: auto-replied', 'auto_submitted'],
            'x-auto-response-suppress' => ['X-Auto-Response-Suppress: All', 'auto_submitted'],
            'precedence bulk' => ['Precedence: bulk', 'auto_submitted'],
            'precedence junk' => ['Precedence: junk', 'auto_submitted'],
            'precedence list' => ['Precedence: list', 'auto_submitted'],
        ];
    }

    public function test_bounces_get_nothing()
    {
        $mb = $this->mailbox();
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'someone@example.test', 'Undelivered Mail Returned to Sender', '', true);
        });
        $this->assertSame('skipped:bounce', ClosedNotices::$last_outcome);
        $this->assertCount(0, $sent);
    }

    public function test_no_reply_senders_and_own_addresses_get_nothing()
    {
        $mb = $this->mailbox();
        $mb->aliases = 'help@example.test';
        $mb->save();
        $other = $this->makeMailbox();
        $this->clockAt('2026-12-28 11:00');
        $outcomes = [];
        $sent = $this->capture(function () use ($mb, $other, &$outcomes) {
            foreach (['noreply@example.test', 'MAILER-DAEMON@example.test', 'postmaster@example.test', 'help@example.test', $other->email] as $from) {
                $this->receive($mb, $from);
                $outcomes[] = ClosedNotices::$last_outcome;
            }
        });
        $this->assertSame(['skipped:no_reply_address', 'skipped:no_reply_address', 'skipped:no_reply_address', 'skipped:own_address', 'skipped:own_address'], $outcomes);
        $this->assertCount(0, $sent);
    }

    public function test_replies_to_an_existing_conversation_get_nothing()
    {
        $mb = $this->mailbox();
        $this->clockAt('2026-12-22 11:00');
        $sent = $this->capture(function () use ($mb) {
            $c = $this->receive($mb, 'pat@example.test');
            ClosedNotices::reset();
            $this->clockAt('2026-12-28 11:00');
            $this->receive($mb, 'pat@example.test', 'Re: Question', '', false, $c->threads()->first());
        });
        $this->assertNull(ClosedNotices::$last_outcome, 'the hook for new conversations did not run for a reply');
        $this->assertCount(0, $sent);
        $this->assertSame(0, $this->noticeCount($mb));
    }

    public function test_core_auto_reply_is_replaced_while_closed()
    {
        $mb = $this->enableCoreAutoReply($this->mailbox());
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'pat@example.test');
        });
        $this->assertCount(1, $sent, 'exactly one auto-reply');
        $this->assertStringStartsWith('Closed until', $sent[0]->getSubject());
    }

    public function test_core_auto_reply_works_as_usual_while_open()
    {
        $mb = $this->enableCoreAutoReply($this->mailbox());
        $this->clockAt('2026-12-22 11:00');
        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'pat@example.test');
        });
        $this->assertCount(1, $sent);
        $this->assertSame('Core auto reply', $sent[0]->getSubject());
    }

    public function test_core_auto_reply_stays_suppressed_for_a_repeat_in_the_same_window()
    {
        $mb = $this->enableCoreAutoReply($this->mailbox());
        $sent = $this->capture(function () use ($mb) {
            $this->clockAt('2026-12-28 11:00');
            $this->receive($mb, 'pat@example.test', 'One');
            $this->clockAt('2026-12-29 11:00');
            $this->receive($mb, 'pat@example.test', 'Two');
        });
        $this->assertCount(1, $sent);
        $this->assertStringStartsWith('Closed until', $sent[0]->getSubject());
    }

    public function test_core_and_module_both_skip_automatic_mail()
    {
        $mb = $this->enableCoreAutoReply($this->mailbox());
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'robot@example.test', 'Auto', "X-Auto-Response-Suppress: All\r\n");
        });
        $this->assertCount(0, $sent);
    }

    public function test_one_decision_per_conversation_even_if_the_clock_ticks_over_a_boundary()
    {
        // Core's filter runs first and sees 15:59:59 (open, so core would
        // send); the module's hook runs a moment later at 16:00:00 (closed).
        // Both must use the first decision so only core's reply goes out.
        $mb = $this->enableCoreAutoReply($this->mailbox());
        $times = [$this->ts('2026-12-22 15:59:59')];
        Clock::$override = function () use (&$times) {
            return count($times) > 1 ? array_shift($times) : $times[0];
        };
        // Runs right after the module's filter (priority 20) and moves the clock.
        $tick = function ($v) use (&$times) {
            $times = [$this->ts('2026-12-22 16:00:00')];
            return $v;
        };
        \Eventy::addFilter('autoreply.should_send', $tick, 30, 1);
        try {
            $sent = $this->capture(function () use ($mb) {
                $this->receive($mb, 'pat@example.test');
            });
        } finally {
            \Eventy::removeFilter('autoreply.should_send', $tick, 30);
        }
        $this->assertCount(1, $sent);
        $this->assertSame('Core auto reply', $sent[0]->getSubject());
        $this->assertSame('open', ClosedNotices::$last_outcome);
    }

    public function test_unconfigured_or_empty_mailbox_does_nothing_and_leaves_core_alone()
    {
        $plain = $this->enableCoreAutoReply($this->makeMailbox());
        $empty = $this->enableCoreAutoReply($this->mailbox(['closures' => [], 'hours_enabled' => '']));
        $off = $this->enableCoreAutoReply($this->mailbox(['enabled' => '']));
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($plain, $empty, $off) {
            $this->receive($plain, 'a@example.test');
            $this->receive($empty, 'b@example.test');
            $this->receive($off, 'c@example.test');
        });
        $this->assertSame('inactive', ClosedNotices::$last_outcome);
        $this->assertCount(3, $sent);
        foreach ($sent as $m) {
            $this->assertSame('Core auto reply', $m->getSubject());
        }
    }

    public function test_invalid_time_zone_sends_nothing_and_does_not_block_core()
    {
        $mb = $this->enableCoreAutoReply($this->mailbox());
        config(['app.timezone' => 'Mars/Olympus']);
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($mb) {
            $this->receive($mb, 'pat@example.test');
        });
        $this->assertSame('inactive', ClosedNotices::$last_outcome);
        $this->assertCount(1, $sent);
        $this->assertSame('Core auto reply', $sent[0]->getSubject());
    }

    public function test_customer_name_is_escaped_in_the_notice()
    {
        $mb = $this->mailbox();
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($mb) {
            $customer = \App\Customer::create('eve@example.test', ['first_name' => 'Eve']);
            // Core strips tags from names it parses; a name stored by an
            // integration or by hand may still hold markup.
            \DB::table('customers')->where('id', $customer->id)->update(['first_name' => '<b>Eve</b>']);
            \Cache::flush();
            $this->receive($mb, $customer->getMainEmail());
        });
        $this->assertCount(1, $sent);
        // Markup in a stored name is no longer a plain word, so the greeting falls
        // back to "there"; either way the raw tag must never reach the notice.
        $this->assertStringContainsString('Hi there,', $sent[0]->getBody());
        $this->assertStringNotContainsString('<b>Eve</b>', $sent[0]->getBody());
        $this->assertStringNotContainsString('Eve', $sent[0]->getBody());
    }

    public function test_reopen_date_follows_the_dst_change()
    {
        // A one-day closure on Saturday March 7 2026; Sunday March 8 the
        // clocks go forward. Hours every day 10:00-16:00.
        $hours = [];
        for ($d = 1; $d <= 7; $d++) {
            $hours[$d] = ['open' => '1', 'from' => '10:00', 'to' => '16:00'];
        }
        $mb = $this->mailbox(['closures' => [['start' => '2026-03-07', 'end' => '2026-03-07', 'label' => '']], 'hours' => $hours]);
        Clock::freeze('2026-03-08 08:30:00 UTC');
        $this->capture(function () use ($mb) {
            $this->receive($mb, 'pat@example.test');
        });
        $row = Notice::where('mailbox_id', $mb->id)->firstOrFail();
        $this->assertSame('2026-03-08 16:00:00', substr((string) $row->reopen_at, 0, 19), '10:00 MDT is 16:00 UTC');
    }
}

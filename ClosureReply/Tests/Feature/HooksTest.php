<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests\Feature;

use Modules\ClosureReply\Hooks;
use Modules\ClosureReply\Jobs\SendClosedNotice;
use Modules\ClosureReply\Services\ClosedNotices;
use Modules\ClosureReply\Services\Guard;
use Modules\ClosureReply\Tests\TestCase;

class HooksTest extends TestCase
{
    public function test_without_the_module_core_sends_its_own_auto_reply_during_a_closure()
    {
        $mb = $this->enableCoreAutoReply($this->configure($this->makeMailbox()));
        $this->clockAt('2026-12-28 11:00');
        Hooks::unregister();
        try {
            $sent = $this->capture(function () use ($mb) {
                $this->receive($mb, 'pat@example.test');
            });
        } finally {
            Hooks::register();
        }
        $this->assertCount(1, $sent);
        $this->assertSame('Core auto reply', $sent[0]->getSubject());
        $this->assertSame(0, $this->noticeCount($mb));
    }

    public function test_the_core_filter_never_turns_a_no_into_a_yes()
    {
        $mb = $this->configure($this->makeMailbox());
        $c = $this->incoming($mb, $this->makeCustomer());
        $this->clockAt('2026-12-22 11:00');
        ClosedNotices::reset();
        $this->assertFalse(Hooks::coreShouldSend(false, $c));
        $this->assertTrue(Hooks::coreShouldSend(true, $c));
        ClosedNotices::reset();
        $this->clockAt('2026-12-28 11:00');
        $this->assertFalse(Hooks::coreShouldSend(true, $c));
    }

    public function test_the_job_never_saves_the_notice_into_the_mailbox()
    {
        $mb = $this->enableCoreAutoReply($this->configure($this->makeMailbox()));
        $this->clockAt('2026-12-28 11:00');
        $this->capture(function () use ($mb) {
            $this->receive($mb, 'pat@example.test');
        });
        $fresh = \App\Mailbox::find($mb->id);
        $this->assertSame('Core auto reply', $fresh->auto_reply_subject);
        $this->assertSame('<p>We got your message.</p>', $fresh->auto_reply_message);
    }

    public function test_the_job_is_cores_auto_reply_job()
    {
        $this->assertTrue(is_subclass_of(SendClosedNotice::class, \App\Jobs\SendAutoReply::class));
    }

    public function test_cores_auto_reply_off_flag_on_the_conversation_is_respected()
    {
        $mb = $this->configure($this->makeMailbox());
        $this->clockAt('2026-12-22 11:00');
        $c = $this->receive($mb, 'pat@example.test');
        $meta = $c->meta ?: [];
        $meta['ar_off'] = true;
        $c->meta = $meta;
        $c->save();

        ClosedNotices::reset();
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($c) {
            $c = \App\Conversation::find($c->id);
            ClosedNotices::handleNew($c, $c->threads()->first(), $c->customer);
        });
        $this->assertSame('queued', ClosedNotices::$last_outcome);
        $this->assertCount(0, $sent);
    }

    public function test_imported_spam_and_chat_conversations_are_skipped()
    {
        $mb = $this->configure($this->makeMailbox());
        $this->clockAt('2026-12-22 11:00');
        $c = $this->receive($mb, 'pat@example.test');
        $thread = $c->threads()->first();

        $c->imported = true;
        $this->assertSame('imported', Guard::reason($c, $thread));
        $c->imported = false;
        $c->status = \App\Conversation::STATUS_SPAM;
        $this->assertSame('spam', Guard::reason($c, $thread));
        $c->status = \App\Conversation::STATUS_ACTIVE;
        $this->assertNull(Guard::reason($c, $thread));
        $c->customer_email = '';
        $this->assertSame('no_email', Guard::reason($c, $thread));
    }

    public function test_harness_style_hook_call_without_a_saved_thread_uses_the_first_thread()
    {
        // Other modules (and the test harness) fire the hook with an unsaved thread.
        $mb = $this->configure($this->makeMailbox());
        $this->clockAt('2026-12-28 11:00');
        $sent = $this->capture(function () use ($mb) {
            $this->incoming($mb, $this->makeCustomer());
        });
        $this->assertSame('skipped:no_thread', ClosedNotices::$last_outcome);
        $this->assertCount(0, $sent);
    }
}

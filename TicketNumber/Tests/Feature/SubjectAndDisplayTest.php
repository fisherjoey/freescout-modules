<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Tests\Feature;

use Modules\TicketNumber\Hooks;
use Modules\TicketNumber\Tests\TestCase;

class SubjectAndDisplayTest extends TestCase
{
    public function test_customer_subject_gets_the_reference_once()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $c = $this->incoming($mb, $this->makeCustomer(), 'Your return');

        $this->assertSame('Re: Your return [CC-00001]', \Eventy::filter('email.reply_to_customer.subject', 'Re: Your return', $c, null));
        $this->assertSame('Re: Re: Your return [CC-00001]', \Eventy::filter('email.reply_to_customer.subject', 'Re: Re: Your return [CC-00001]', $c, null));
        $this->assertSame('[cc-00001] Re: x', \Eventy::filter('email.reply_to_customer.subject', '[cc-00001] Re: x', $c, null));
    }

    public function test_customer_subject_can_be_turned_off()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, 'CC-{number:5}', ['customer_subject' => 0]);
        $c = $this->incoming($mb, $this->makeCustomer(), 'Your return');

        $this->assertSame('Re: Your return', \Eventy::filter('email.reply_to_customer.subject', 'Re: Your return', $c, null));
        $this->assertSame('Auto: x', \Eventy::filter('email.auto_reply.subject', 'Auto: x', $c));
    }

    public function test_conversation_without_reference_keeps_core_subject()
    {
        $mb = $this->makeMailbox();
        $c = $this->incoming($mb, $this->makeCustomer(), 'Old one');
        $this->configure($mb);

        $this->assertSame('Re: Old one', \Eventy::filter('email.reply_to_customer.subject', 'Re: Old one', $c, null));
        $this->assertSame('[#' . $c->number . '] Old one', \Eventy::filter('email.user_notification.subject', '[#' . $c->number . '] Old one', $c));
    }

    public function test_auto_reply_and_staff_notification_subjects()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $c = $this->incoming($mb, $this->makeCustomer(), 'Hi');

        $this->assertSame('Received: Hi [CC-00001]', \Eventy::filter('email.auto_reply.subject', 'Received: Hi', $c));
        $core = '[#' . $c->number . '] Hi';
        $this->assertSame('[#' . $c->number . ' CC-00001] Hi', \Eventy::filter('email.user_notification.subject', $core, $c));
        // A subject another module already rewrote is left alone.
        $this->assertSame('Custom: Hi', \Eventy::filter('email.user_notification.subject', 'Custom: Hi', $c));
    }

    public function test_outgoing_reply_job_builds_the_subject_with_the_reference()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $cust = $this->makeCustomer();
        $c = $this->incoming($mb, $cust, 'Tax slips');
        $this->customerThread($c, $cust);
        $user = $this->makeUser(true);
        $reply = \App\Thread::create($c, \App\Thread::TYPE_MESSAGE, 'Thanks, received.', [
            'created_by_user_id' => $user->id,
            'source_via' => \App\Thread::PERSON_USER,
            'source_type' => \App\Thread::SOURCE_TYPE_WEB,
        ]);
        $c->threads_count = 2;

        // Nothing may leave the box. The job reconfigures the mailer from the
        // mailbox settings and swaps the Mail facade; core fires
        // mail.reapply_mail_config right after, so put an in-memory mailer
        // (Laravel's ArrayTransport) back each time.
        $transport = new \Illuminate\Mail\Transport\ArrayTransport();
        $mailer = new \Illuminate\Mail\Mailer(app('view'), new \Swift_Mailer($transport), app('events'));
        $mailer->alwaysFrom($mb->email);
        $keep = function () use ($mailer) {
            \Mail::swap($mailer);
        };
        $keep();
        \Eventy::addAction('mail.reapply_mail_config', $keep, 1, 0);
        try {
            $job = new \App\Jobs\SendReplyToCustomer($c->fresh(), collect([$reply]), $cust);
            $job->handle();
        } finally {
            \Eventy::removeAction('mail.reapply_mail_config', $keep, 1);
            \App\Misc\Mail::$last_mail_config_hash = '';
            \Mail::clearResolvedInstance('mailer');
        }

        $sent = [];
        foreach ($transport->messages() as $message) {
            $sent[] = $message->getSubject();
        }
        // Core decides whether to add "Re:"; the module only appends the reference.
        $this->assertCount(1, $sent);
        $this->assertMatchesRegularExpression('/^(Re: )?Tax slips \[CC-00001\]$/', $sent[0]);
    }

    public function test_search_finds_a_conversation_by_reference()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $admin = $this->makeUser(true);
        $first = $this->incoming($mb, $cust1 = $this->makeCustomer(), 'First');
        $c = $this->incoming($mb, $cust2 = $this->makeCustomer(), 'Second');
        // Core's search joins threads, so each conversation needs one.
        $this->customerThread($first, $cust1);
        $this->customerThread($c, $cust2);

        $ids = \App\Conversation::search('CC-00002', [], $admin)->pluck('id')->all();
        $this->assertSame([$c->id], array_map('intval', $ids));
        $ids = \App\Conversation::search('[CC-00002]', [], $admin)->pluck('id')->all();
        $this->assertContains($c->id, array_map('intval', $ids));
    }

    public function test_list_column_and_header_badge_show_the_reference()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $c = $this->incoming($mb, $this->makeCustomer());
        $old = $this->incoming($this->makeMailbox(), $this->makeCustomer());

        $td = $this->capture(function () use ($c) { Hooks::tableTd($c); });
        $this->assertStringContainsString('>CC-00001</a>', $td);
        $this->assertSame('<td class="tn-col"></td>', $this->capture(function () use ($old) { Hooks::tableTd($old); }));
        $this->assertStringContainsString('<th class="tn-col">', $this->capture(function () { Hooks::tableTh(); }));
        $this->assertStringContainsString('CC-00001', $this->capture(function () use ($c, $mb) { Hooks::viewBadge($c, $mb); }));
        $this->assertSame('', $this->capture(function () use ($old) { Hooks::viewBadge($old, null); }));
    }

    public function test_table_preload_uses_one_query_for_the_page()
    {
        $mb = $this->makeMailbox();
        $old = $this->incoming($mb, $this->makeCustomer());
        $this->configure($mb);
        $convs = collect([$old]);
        for ($i = 0; $i < 5; $i++) {
            $convs->push($this->incoming($mb, $this->makeCustomer()));
        }
        Hooks::reset();
        $this->capture(function () { Hooks::tableTh(); });

        $queries = 0;
        \DB::listen(function () use (&$queries) {
            $queries++;
        });
        $count = function (callable $fn) use (&$queries) {
            $before = $queries;
            $fn();
            return $queries - $before;
        };

        // Other enabled modules may hook the same filter, so count the module's own handler.
        $this->assertSame(1, $count(function () use ($convs) {
            Hooks::preloadTable($convs);
        }), 'one query for the whole page');

        // Through core's filter, as the conversations table calls it.
        Hooks::reset();
        $this->capture(function () { Hooks::tableTh(); });
        $this->assertSame($convs, \Eventy::filter('conversations_table.preload_table_data', $convs));

        $html = '';
        $this->assertSame(0, $count(function () use ($convs, &$html) {
            $html = $this->capture(function () use ($convs) {
                foreach ($convs as $c) {
                    Hooks::tableTd($c);
                }
            });
        }), 'no query per row');
        $this->assertStringContainsString('>CC-00001</a>', $html);
        $this->assertStringContainsString('>CC-00005</a>', $html);
        $this->assertSame(1, substr_count($html, '<td class="tn-col"></td>'), 'the conversation from before the format has no reference');
    }

    public function test_no_column_until_a_mailbox_uses_the_module()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $this->assertSame('', $this->capture(function () { Hooks::tableTh(); }));
        $this->assertSame('', $this->capture(function () use ($c) { Hooks::tableTd($c); }));
    }

    public function test_output_is_escaped_even_if_the_database_was_tampered_with()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $c = $this->incoming($mb, $this->makeCustomer());
        \DB::table('tn_references')->where('conversation_id', $c->id)->update(['reference' => '<script>x</script>']);
        Hooks::reset();

        foreach ([function () use ($c) { Hooks::tableTd($c); }, function () use ($c, $mb) { Hooks::viewBadge($c, $mb); }] as $fn) {
            $html = $this->capture($fn);
            $this->assertStringNotContainsString('<script>', $html);
            $this->assertStringContainsString('&lt;script&gt;', $html);
        }
    }

    private function capture(callable $fn)
    {
        ob_start();
        $fn();
        return ob_get_clean();
    }
}

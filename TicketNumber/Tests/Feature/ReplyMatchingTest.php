<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Tests\Feature;

use Modules\TicketNumber\Hooks;
use Modules\TicketNumber\Services\ReplyMatcher;
use Modules\TicketNumber\Services\TicketNumbers;
use Modules\TicketNumber\Tests\TestCase;

/**
 * Customer replies go through the same two steps core uses in
 * FetchEmails::processMessage(): the fetch_emails.data_to_save filter, then
 * FetchEmails::saveCustomerThread(). Only the IMAP read is skipped.
 */
class ReplyMatchingTest extends TestCase
{
    private function started($mailbox, $customer, $subject = 'My return')
    {
        $c = $this->incoming($mailbox, $customer, $subject);
        $this->customerThread($c, $customer);
        return $c;
    }

    public function test_token_extraction_handles_every_shape()
    {
        // Only the first token that can be a module reference is returned.
        $this->assertSame([['type' => 'reference', 'value' => 'CC-00042']],
            ReplyMatcher::extractTokens('Re: Fwd: Return [CC-00042] and [#12] [ #13 ] [#CC-7] [CC-00043]'));
        // Core numbers, plain digits, tags without a digit and junk are skipped.
        $this->assertSame([['type' => 'reference', 'value' => 'CC-7']],
            ReplyMatcher::extractTokens('[#12] [ #13 ] [12] [] [<b>] [EXTERNAL] [a b] [#CC-7] [CC-8]'));
        $this->assertSame([], ReplyMatcher::extractTokens('Re: [#12] [#99999999999] [12]'));
        $this->assertSame([], ReplyMatcher::extractTokens('No reference here'));
        $this->assertSame([], ReplyMatcher::extractTokens(null));
        $this->assertSame([], ReplyMatcher::extractTokens('[' . str_repeat('A', 80) . '1]'));
        $this->assertSame([['type' => 'reference', 'value' => '2026-00042']], ReplyMatcher::extractTokens('RE: [2026-00042]'));
    }

    public function test_new_format_reference_resolves_to_its_conversation()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $cust = $this->makeCustomer();
        $this->started($mb, $this->makeCustomer());
        $mine = $this->started($mb, $cust);
        $this->assertSame('CC-00002', $this->ref($mine));

        $got = $this->receive($mb, $cust->getMainEmail(), 'Re: My return [CC-00002]');
        $this->assertSame($mine->id, $got->id);
        $this->assertSame(2, $got->threads()->where('type', \App\Thread::TYPE_CUSTOMER)->count(), 'reply appended to the existing conversation');
    }

    public function test_reference_match_is_case_insensitive_and_accepts_a_hash()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $cust = $this->makeCustomer();
        $mine = $this->started($mb, $cust);

        $this->assertSame($mine->id, $this->receive($mb, $cust->getMainEmail(), 're: [cc-00001]')->id);
        $this->assertSame($mine->id, $this->receive($mb, $cust->getMainEmail(), 'Re: [#CC-00001]')->id);
    }

    public function test_core_number_does_not_match_even_for_a_conversation_from_before_the_module()
    {
        // Core's [#123] numbers are small and sequential, so they are easy to
        // guess. Only the module's own references are read. Such conversations
        // still thread normally through core's header matching.
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $old = $this->started($mb, $cust);
        $this->configure($mb);
        $this->assertNull($this->ref($old));

        $this->assertNotSame($old->id, $this->receive($mb, $cust->getMainEmail(), 'Re: [#' . $old->number . '] My return')->id);
        $this->assertSame($old->id, $this->receive($mb, $cust->getMainEmail(), 'Re: [#' . $old->number . '] My return', $old->threads()->first())->id);
    }

    public function test_a_prefix_never_matches_another_mailboxs_conversation()
    {
        $a = $this->makeMailbox();
        $b = $this->makeMailbox();
        $this->configure($a, 'CC-{number:5}');
        $this->configure($b, 'CC-{number:5}');
        $cust = $this->makeCustomer();
        $in_a = $this->started($a, $cust);
        $in_b = $this->started($b, $this->makeCustomer());
        $this->assertSame($this->ref($in_a), $this->ref($in_b), 'same reference text in two mailboxes');

        // The customer of A writes to B quoting "their" reference: B's conversation
        // is not theirs, A's is in another mailbox. A new conversation opens in B.
        $got = $this->receive($b, $cust->getMainEmail(), 'Re: [CC-00001]');
        $this->assertNotSame($in_a->id, $got->id);
        $this->assertNotSame($in_b->id, $got->id);
        $this->assertSame($b->id, $got->mailbox_id);

        // Same for the old-style core number of A's conversation.
        $got = $this->receive($b, $cust->getMainEmail(), 'Re: [#' . $in_a->number . ']');
        $this->assertNotSame($in_a->id, $got->id);
    }

    public function test_same_customer_in_two_mailboxes_gets_the_receiving_mailboxs_conversation()
    {
        $a = $this->makeMailbox();
        $b = $this->makeMailbox();
        $this->configure($a, 'CC-{number:5}');
        $this->configure($b, 'CC-{number:5}');
        $cust = $this->makeCustomer();
        $in_a = $this->started($a, $cust);
        $in_b = $this->started($b, $cust);

        $this->assertSame($in_b->id, $this->receive($b, $cust->getMainEmail(), 'Re: [CC-00001]')->id);
        $this->assertSame($in_a->id, $this->receive($a, $cust->getMainEmail(), 'Re: [CC-00001]')->id);
    }

    public function test_a_stranger_quoting_a_reference_does_not_join_the_conversation()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $c = $this->started($mb, $this->makeCustomer());

        $got = $this->receive($mb, 'stranger@example.test', 'Re: [CC-00001]');
        $this->assertNotSame($c->id, $got->id);
        $got = $this->receive($mb, 'stranger@example.test', 'Re: [#' . $c->number . ']');
        $this->assertNotSame($c->id, $got->id);
    }

    public function test_header_match_always_wins_over_the_subject()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $cust = $this->makeCustomer();
        $first = $this->started($mb, $cust);
        $second = $this->started($mb, $cust);
        $header_thread = $first->threads()->first();

        $got = $this->receive($mb, $cust->getMainEmail(), 'Re: [CC-00002]', $header_thread);
        $this->assertSame($first->id, $got->id);
        $this->assertNotSame($second->id, $got->id);
    }

    public function test_subject_matching_can_be_turned_off()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, 'CC-{number:5}', ['match_subject' => 0]);
        $cust = $this->makeCustomer();
        $c = $this->started($mb, $cust);

        $this->assertNotSame($c->id, $this->receive($mb, $cust->getMainEmail(), 'Re: [CC-00001]')->id);
    }

    public function test_unconfigured_mailbox_behaves_exactly_like_core()
    {
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $c = $this->started($mb, $cust);

        $this->assertNotSame($c->id, $this->receive($mb, $cust->getMainEmail(), 'Re: [#' . $c->number . ']')->id);
    }

    public function test_bounces_and_staff_messages_are_left_alone()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $cust = $this->makeCustomer();
        $this->started($mb, $cust);
        $data = ['mailbox' => $mb, 'prev_thread' => null, 'from' => $cust->getMainEmail(), 'subject' => 'Re: [CC-00001]',
            'message' => $this->fakeMessage($cust->getMainEmail()), 'to' => [$mb->email], 'cc' => []];

        $this->assertNull(ReplyMatcher::filterFetchedData($data + ['message_from_customer' => true, 'is_bounce' => true])['prev_thread']);
        $this->assertNull(ReplyMatcher::filterFetchedData($data + ['message_from_customer' => false, 'is_bounce' => false])['prev_thread']);
        $this->assertNotNull(ReplyMatcher::filterFetchedData($data + ['message_from_customer' => true, 'is_bounce' => false])['prev_thread']);
    }

    public function test_deleted_conversations_are_not_matched()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $cust = $this->makeCustomer();
        $c = $this->started($mb, $cust);
        $c->state = \App\Conversation::STATE_DELETED;
        $c->save();

        $this->assertNotSame($c->id, $this->receive($mb, $cust->getMainEmail(), 'Re: [CC-00001]')->id);
    }

    public function test_ambiguous_reference_after_a_move_matches_nothing()
    {
        $a = $this->makeMailbox();
        $b = $this->makeMailbox();
        $this->configure($a, 'CC-{number:5}');
        $this->configure($b, 'CC-{number:5}');
        $cust = $this->makeCustomer();
        $from_a = $this->started($a, $cust);
        $in_b = $this->started($b, $cust);
        // Move A's conversation into B: two conversations in B now read CC-00001.
        \DB::table('conversations')->where('id', $from_a->id)->update(['mailbox_id' => $b->id]);

        $got = $this->receive($b, $cust->getMainEmail(), 'Re: [CC-00001]');
        $this->assertNotContains($got->id, [$from_a->id, $in_b->id]);
    }

    public function test_module_off_then_on_keeps_every_conversation_reachable()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $cust = $this->makeCustomer();
        $with_ref = $this->started($mb, $cust);
        $numbers_before = \DB::table('conversations')->pluck('number', 'id')->all();

        Hooks::unregister();
        try {
            // Disabled: core header matching still threads replies, subjects are core's own.
            $got = $this->receive($mb, $cust->getMainEmail(), 'Re: My return [CC-00001]', $with_ref->threads()->first());
            $this->assertSame($with_ref->id, $got->id);
            $this->assertSame('Re: x', \Eventy::filter('email.reply_to_customer.subject', 'Re: x', $with_ref, null));
            // A conversation created while the module is off gets no reference.
            $while_off = $this->started($mb, $cust, 'While off');
            $this->assertNull($this->ref($while_off));
        } finally {
            Hooks::register();
        }

        // Back on: the old reference resolves again. The while-off conversation has
        // no reference, so only core's header matching reaches it (core numbers
        // are never matched by subject).
        $this->assertSame($with_ref->id, $this->receive($mb, $cust->getMainEmail(), 'Re: [CC-00001]')->id);
        $this->assertSame($while_off->id, $this->receive($mb, $cust->getMainEmail(), 'Re: While off', $while_off->threads()->first())->id);
        $while_off->status = \App\Conversation::STATUS_PENDING;
        $while_off->save();
        $this->assertNull($this->ref($while_off), 'no reference is added retroactively');
        $after = \DB::table('conversations')->pluck('number', 'id')->all();
        foreach ($numbers_before as $id => $n) {
            $this->assertSame($n, $after[$id]);
        }
        $new = $this->started($mb, $cust);
        $this->assertSame('CC-00002', $this->ref($new));
    }
}

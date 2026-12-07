<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Tests\Feature;

use Modules\TicketNumber\Entities\MailboxSetting;
use Modules\TicketNumber\Http\Controllers\TicketNumberController;
use Modules\TicketNumber\Services\ReplyMatcher;
use Modules\TicketNumber\Services\TicketNumbers;
use Modules\TicketNumber\Tests\TestCase;

/**
 * The subject fallback must never let someone other than the conversation's
 * customer attach mail to it or add recipients to it.
 *
 * The attack (review C1): an outsider sends from their own domain, so SPF,
 * DKIM and DMARC pass. The mail carries "Reply-To: <client>", "Cc: <exfil>"
 * and a subject packed with references. Core takes the sender from Reply-To,
 * and on a matched reply merges the incoming To/Cc into the conversation's
 * Cc, which the staff reply form then pre-fills.
 */
class SubjectMatchSecurityTest extends TestCase
{
    private function started($mailbox, $customer, $subject = 'My return')
    {
        $c = $this->incoming($mailbox, $customer, $subject);
        $this->customerThread($c, $customer);
        return $c;
    }

    private function customerThreadCount($conversation)
    {
        return \App\Thread::where('conversation_id', $conversation->id)->where('type', \App\Thread::TYPE_CUSTOMER)->count();
    }

    public function test_reply_to_attack_with_a_packed_subject_neither_attaches_nor_adds_cc()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $this->started($mb, $this->makeCustomer());
        $this->started($mb, $this->makeCustomer());
        $client = $this->makeCustomer();
        $victim = $this->started($mb, $client, 'T1 slips');
        $this->assertSame('CC-00003', $this->ref($victim));

        $tokens = '';
        for ($i = 1; $i <= 150; $i++) {
            $tokens .= '[CC-' . str_pad($i, 5, '0', STR_PAD_LEFT) . ']';
        }
        $got = $this->receive($mb, 'attacker@evil.test', 'Re: ' . $tokens, null, [
            'reply_to' => $client->getMainEmail(),
            'cc' => ['exfil@evil.test'],
            'to' => [$mb->email, 'exfil2@evil.test'],
        ]);

        $this->assertNotSame($victim->id, $got->id, 'the attacker mail opened its own conversation');
        $victim = $victim->fresh();
        $this->assertNotContains('exfil@evil.test', $victim->getCcArray());
        $this->assertNotContains('exfil2@evil.test', $victim->getCcArray());
        $this->assertSame($client->getMainEmail(), $victim->customer_email);
        $this->assertSame(1, $this->customerThreadCount($victim));
    }

    public function test_reply_to_attack_with_core_number_tokens_does_not_attach()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $victim = $this->started($mb, $client);

        $tokens = '';
        for ($i = max(1, $victim->number - 5); $i <= $victim->number + 5; $i++) {
            $tokens .= '[#' . $i . ']';
        }
        $got = $this->receive($mb, 'attacker@evil.test', 'Re: ' . $tokens, null, [
            'reply_to' => $client->getMainEmail(),
            'cc' => ['exfil@evil.test'],
        ]);

        $this->assertNotSame($victim->id, $got->id);
        $this->assertNotContains('exfil@evil.test', $victim->fresh()->getCcArray());
    }

    public function test_reply_to_the_customer_is_not_enough_even_with_the_exact_reference()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $victim = $this->started($mb, $client);

        $got = $this->receive($mb, 'attacker@evil.test', 'Re: My return [CC-00001]', null, [
            'reply_to' => $client->getMainEmail(),
        ]);
        $this->assertNotSame($victim->id, $got->id);
    }

    public function test_customer_from_with_a_foreign_reply_to_is_not_matched()
    {
        // Core would record the Reply-To address as the sender and make it the
        // conversation's customer email, so the module refuses the match.
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $c = $this->started($mb, $client);

        $got = $this->receive($mb, $client->getMainEmail(), 'Re: [CC-00001]', null, ['reply_to' => 'someone@elsewhere.test']);
        $this->assertNotSame($c->id, $got->id);
        $this->assertSame($client->getMainEmail(), $c->fresh()->customer_email);
    }

    public function test_reply_to_equal_to_from_is_fine()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $c = $this->started($mb, $client);

        $got = $this->receive($mb, $client->getMainEmail(), 'Re: [CC-00001]', null, ['reply_to' => strtoupper($client->getMainEmail())]);
        $this->assertSame($c->id, $got->id);
    }

    public function test_a_cc_participant_who_is_not_the_customer_is_not_matched()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $c = $this->started($mb, $client);
        $c->setCc(['spouse@example.test']);
        $c->save();

        $got = $this->receive($mb, 'spouse@example.test', 'Re: [CC-00001]');
        $this->assertNotSame($c->id, $got->id);
    }

    public function test_another_address_of_the_same_customer_is_matched()
    {
        // Core's own participant check accepts the customer's other addresses.
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $client->addEmail('second@example.test');
        $c = $this->started($mb, $client);

        $this->assertSame($c->id, $this->receive($mb, 'second@example.test', 'Re: [CC-00001]')->id);
    }

    public function test_a_subject_match_never_adds_recipients()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $c = $this->started($mb, $client);

        $got = $this->receive($mb, $client->getMainEmail(), 'Re: [CC-00001]', null, [
            'cc' => ['added@example.test'],
            'to' => [$mb->email, 'also-added@example.test'],
        ]);

        $this->assertSame($c->id, $got->id, 'the genuine customer reply is matched');
        $this->assertSame([], $got->fresh()->getCcArray());
        $thread = \App\Thread::where('conversation_id', $c->id)->orderBy('id', 'desc')->first();
        $this->assertSame([], $thread->getCcArray());
        $this->assertNotContains('also-added@example.test', $thread->getToArray());
    }

    public function test_a_header_match_keeps_core_cc_handling()
    {
        // Only a match the module made has its recipients dropped.
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $c = $this->started($mb, $client);

        $got = $this->receive($mb, $client->getMainEmail(), 'Re: [CC-00001]', $c->threads()->first(), ['cc' => ['colleague@example.test']]);
        $this->assertSame($c->id, $got->id);
        $this->assertContains('colleague@example.test', $got->fresh()->getCcArray());
    }

    public function test_only_the_first_reference_in_the_subject_counts()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $this->started($mb, $this->makeCustomer());
        $mine = $this->started($mb, $client);
        $this->assertSame('CC-00002', $this->ref($mine));

        $got = $this->receive($mb, $client->getMainEmail(), 'Re: [CC-00001] [CC-00002]');
        $this->assertNotSame($mine->id, $got->id);

        $this->assertSame([['type' => 'reference', 'value' => 'CC-00001']], ReplyMatcher::extractTokens('[CC-00001][CC-00002][CC-00003]'));
    }

    public function test_tags_without_a_digit_are_not_references()
    {
        // Mail gateways prepend tags such as [EXTERNAL]. A reference always
        // contains its number, so such a tag is skipped, not taken as the first token.
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $c = $this->started($mb, $client);

        $this->assertSame($c->id, $this->receive($mb, $client->getMainEmail(), '[EXTERNAL] Re: My return [CC-00001]')->id);
    }

    public function test_core_number_tokens_are_never_used()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $c = $this->started($mb, $client);

        $this->assertSame([], ReplyMatcher::extractTokens('Re: [#' . $c->number . ']'));
        $this->assertNotSame($c->id, $this->receive($mb, $client->getMainEmail(), 'Re: [#' . $c->number . '] My return')->id);
    }

    public function test_only_the_start_of_the_subject_is_scanned()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $c = $this->started($mb, $client);

        $this->assertSame(200, ReplyMatcher::SCAN_LENGTH);
        $far = 'Re: ' . str_repeat('x', 250) . ' [CC-00001]';
        $this->assertNotSame($c->id, $this->receive($mb, $client->getMainEmail(), $far)->id);
        $near = 'Re: ' . str_repeat('x', 150) . ' [CC-00001]';
        $this->assertSame($c->id, $this->receive($mb, $client->getMainEmail(), $near)->id);
    }

    public function test_no_from_header_means_no_match()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $client = $this->makeCustomer();
        $this->started($mb, $client);
        $data = [
            'mailbox' => $mb, 'prev_thread' => null, 'from' => $client->getMainEmail(), 'subject' => 'Re: [CC-00001]',
            'message_from_customer' => true, 'is_bounce' => false, 'cc' => [], 'to' => [$mb->email],
        ];

        $this->assertNull(ReplyMatcher::filterFetchedData($data + ['message' => null])['prev_thread']);
        $this->assertNull(ReplyMatcher::filterFetchedData($data + ['message' => $this->fakeMessage([])])['prev_thread']);
        $this->assertNull(ReplyMatcher::filterFetchedData($data + ['message' => $this->fakeMessage([$client->getMainEmail(), 'x@evil.test'])])['prev_thread'], 'more than one From address');
        $this->assertNotNull(ReplyMatcher::filterFetchedData($data + ['message' => $this->fakeMessage($client->getMainEmail())])['prev_thread']);
    }

    public function test_subject_matching_is_off_unless_an_admin_turns_it_on()
    {
        $mb = $this->makeMailbox();
        $this->assertSame([], TicketNumbers::saveSettings($mb->id, ['format' => 'CC-{number:5}', 'customer_subject' => 1]));
        $this->assertFalse(MailboxSetting::find($mb->id)->match_subject);

        // The column default is off too, for rows written any other way.
        $other = $this->makeMailbox();
        \DB::table('tn_mailbox_settings')->insert(['mailbox_id' => $other->id, 'format' => 'X-{number}']);
        $this->assertFalse(MailboxSetting::find($other->id)->match_subject);

        // The settings page leaves the box unticked for a mailbox without settings.
        $fresh = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $view = app()->make(TicketNumberController::class)->settings($fresh->id);
        $this->assertFalse($view->getData()['match_subject']);

        // With the defaults, a genuine reply quoting its reference is not matched.
        $client = $this->makeCustomer();
        $c = $this->started($mb, $client);
        $this->assertNotSame($c->id, $this->receive($mb, $client->getMainEmail(), 'Re: [CC-00001]')->id);
    }

    public function test_upgrade_turns_matching_off_for_existing_mailboxes()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $this->assertTrue(MailboxSetting::find($mb->id)->match_subject);

        $file = dirname(__DIR__, 2) . '/Database/Migrations/2026_12_07_100002_turn_off_subject_matching.php';
        $this->assertFileExists($file);
        if (!class_exists('TurnOffSubjectMatching', false)) {
            require_once $file;
        }
        (new \TurnOffSubjectMatching())->disableExisting();

        $this->assertFalse(MailboxSetting::find($mb->id)->match_subject);
    }
}

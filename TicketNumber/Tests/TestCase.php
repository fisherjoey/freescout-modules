<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Tests;

use Modules\TicketNumber\Hooks;
use Modules\TicketNumber\Services\TicketNumbers;

abstract class TestCase extends \FreeScoutModules\Harness\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TicketNumbers::$clock = null;
        Hooks::reset();
    }

    protected function tearDown(): void
    {
        TicketNumbers::$clock = null;
        Hooks::reset();
        parent::tearDown();
    }

    /** Give a mailbox a format; fails the test on validation errors. */
    protected function configure($mailbox, $format = 'CC-{number:5}', array $extra = [])
    {
        $errors = TicketNumbers::saveSettings($mailbox->id, array_merge([
            'format' => $format,
            'customer_subject' => 1,
            'match_subject' => 1,
        ], $extra));
        $this->assertSame([], $errors);
        Hooks::reset();
    }

    protected function clockAt($datetime)
    {
        $date = new \DateTimeImmutable($datetime);
        TicketNumbers::$clock = function () use ($date) {
            return $date;
        };
    }

    protected function draft($mailbox, $customer, $subject = 'Draft')
    {
        $folder = $mailbox->folders()->where('type', \App\Folder::TYPE_DRAFTS)->first()
            ?: $mailbox->folders()->first();
        $c = new \App\Conversation();
        $c->type = \App\Conversation::TYPE_EMAIL;
        $c->subject = $subject;
        $c->mailbox_id = $mailbox->id;
        $c->folder_id = $folder->id;
        $c->customer_id = $customer->id;
        $c->customer_email = $customer->getMainEmail();
        $c->status = \App\Conversation::STATUS_ACTIVE;
        $c->state = \App\Conversation::STATE_DRAFT;
        $c->source_via = \App\Thread::PERSON_USER;
        $c->source_type = \App\Conversation::SOURCE_TYPE_WEB;
        $c->save();
        return $c;
    }

    /** A published customer message in the conversation, as core stores it. */
    protected function customerThread($conversation, $customer, $body = 'Hello')
    {
        return \App\Thread::create($conversation, \App\Thread::TYPE_CUSTOMER, $body, [
            'from' => $customer->getMainEmail(),
            'to' => [$conversation->mailbox->email],
            'customer_id' => $customer->id,
            'created_by_customer_id' => $customer->id,
            'source_via' => \App\Thread::PERSON_CUSTOMER,
            'source_type' => \App\Thread::SOURCE_TYPE_EMAIL,
        ]);
    }

    /**
     * Receive a customer email the way core does in FetchEmails::processMessage():
     * core takes the sender from Reply-To when there is one, otherwise from the
     * From header, runs the fetch_emails.data_to_save filter, then calls
     * FetchEmails::saveCustomerThread(). Only the IMAP read is skipped.
     *
     * @param string $from the From header address
     * @param \App\Thread|null $header_match what core's Message-ID matching found
     * @param array $extra reply_to, or any data_to_save key to override (to, cc, ...)
     */
    protected function receive($mailbox, $from, $subject, $header_match = null, array $extra = [])
    {
        $reply_to = $extra['reply_to'] ?? null;
        unset($extra['reply_to']);

        $data = \Eventy::filter('fetch_emails.data_to_save', array_merge([
            'mailbox' => $mailbox,
            'message_id' => uniqid('reply-', true) . '@example.test',
            'prev_thread' => $header_match,
            'from' => $reply_to ?: $from,
            'to' => [$mailbox->email],
            'cc' => [],
            'bcc' => [],
            'subject' => $subject,
            'body' => 'Reply body',
            'attachments' => [],
            'message' => $this->fakeMessage($from, $reply_to),
            'is_bounce' => false,
            'message_from_customer' => true,
            'user' => null,
            'date' => now(),
        ], $extra));

        $fetch = new \App\Console\Commands\FetchEmails();
        $fetch->saveCustomerThread($data['mailbox'], $data['message_id'], $data['prev_thread'], $data['from'],
            $data['to'], $data['cc'], $data['bcc'], $data['subject'], $data['body'], $data['attachments'],
            "Subject: test\r\n", $data['date'], !empty($data['is_bounce']));

        $thread = \App\Thread::where('message_id', $data['message_id'])->firstOrFail();
        return $thread->conversation;
    }

    /**
     * Stand-in for the IMAP message core passes as data_to_save['message'].
     * getFrom() and getReplyTo() return a Webklex Attribute of Address objects,
     * like the real message.
     */
    protected function fakeMessage($from, $reply_to = null)
    {
        $list = function ($name, $emails) {
            $values = [];
            foreach ((array) $emails as $e) {
                $values[] = new \Webklex\PHPIMAP\Address((object) ['mail' => $e, 'full' => $e]);
            }
            return new \Webklex\PHPIMAP\Attribute($name, $values);
        };
        return new class($list('from', $from), $list('reply_to', $reply_to ?: [])) {
            private $from;
            private $reply_to;

            public function __construct($from, $reply_to)
            {
                $this->from = $from;
                $this->reply_to = $reply_to;
            }

            public function getFrom()
            {
                return $this->from;
            }

            public function getReplyTo()
            {
                return $this->reply_to;
            }

            public function getHeader()
            {
                return "Subject: test\r\n";
            }
        };
    }

    protected function ref($conversation)
    {
        TicketNumbers::clearCache();
        return TicketNumbers::referenceFor($conversation);
    }
}

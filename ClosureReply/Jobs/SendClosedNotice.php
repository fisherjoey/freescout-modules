<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Jobs;

/**
 * Core's auto-reply job with the closed notice as its subject and message.
 *
 * Everything else is core's: the mail driver set from the mailbox, the
 * Auto-Submitted: auto-replied header, In-Reply-To/References, the auto-reply
 * Message-ID, replying from the alias the customer wrote to, the send log
 * entry (so core's own auto-reply loop counter sees this mail) and the
 * conversation's "auto reply off" flag.
 */
class SendClosedNotice extends \App\Jobs\SendAutoReply
{
    /** @var string rendered plain-text subject */
    public $notice_subject = '';

    /** @var string rendered, sanitised HTML body */
    public $notice_body = '';

    public function __construct($conversation, $thread, $mailbox, $customer, $subject = '', $body = '')
    {
        parent::__construct($conversation, $thread, $mailbox, $customer);
        $this->notice_subject = (string) $subject;
        $this->notice_body = (string) $body;
    }

    public function handle()
    {
        // core's AutoReply mailable reads the mailbox's auto-reply text. Give
        // it the notice on a copy that is never saved.
        $mailbox = clone $this->mailbox;
        $mailbox->auto_reply_subject = $this->notice_subject;
        $mailbox->auto_reply_message = $this->notice_body;
        $this->mailbox = $mailbox;

        parent::handle();
    }
}

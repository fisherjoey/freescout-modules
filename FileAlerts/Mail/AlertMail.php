<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Mail;

use Illuminate\Mail\Mailable;
use Modules\FileAlerts\Services\Text;

/**
 * One alert email (pool alert, daily list or weekly summary), built like
 * core's own user emails: core's mailable preparation, the system email
 * layout, an HTML and a plain text part. Every value is escaped in the views.
 */
class AlertMail extends Mailable
{
    public $kind;
    public $payload;
    public $user;
    public $from_address;
    public $ref;
    public $domain;

    public function __construct($kind, array $payload, $user, $from = null, $ref = null, $domain = null)
    {
        $this->kind = $kind;
        $this->payload = $payload;
        $this->user = $user;
        $this->from_address = is_array($from) ? $from : null;
        $this->ref = $ref ?: \Modules\FileAlerts\Services\ReplyGuard::token($user ? $user->id : 0);
        $this->domain = $domain ?: 'localhost';
    }

    public function subjectLine()
    {
        $p = $this->payload;
        $test = !empty($p['test']) ? __('Test:') . ' ' : '';
        if ($this->kind === 'pool') {
            return Text::t('A file is ready for you: :client, :stage', ['client' => $p['client'] ?? '', 'stage' => $p['stage'] ?? '']);
        }
        if ($this->kind === 'digest') {
            $n = (int) ($p['total'] ?? 0);
            return $test . ($n === 1 ? __('Your files today: 1 needs attention') : Text::t('Your files today: :n need attention', ['n' => $n]));
        }
        $t = $p['totals'] ?? [];
        return $test . Text::t('Weekly file summary: :late late, :due due soon, :stuck stuck', [
            'late' => (int) ($t['late'] ?? 0), 'due' => (int) ($t['due_soon'] ?? 0), 'stuck' => (int) ($t['stuck'] ?? 0),
        ]);
    }

    public function build()
    {
        \MailHelper::prepareMailable($this);
        $vars = ['p' => $this->payload, 'user' => $this->user, 'subject_line' => $this->subjectLine(), 'ref' => $this->ref];
        $mail = $this->subject($this->subjectLine())
            ->view('filealerts::emails.' . $this->kind, $vars)
            ->text('filealerts::emails.' . $this->kind . '_text', $vars);
        if ($this->from_address && !empty($this->from_address['address'])) {
            $mail->from($this->from_address['address'], $this->from_address['name'] ?? null);
        }
        // Replies go back to the reader, never into the sending mailbox; see ReplyGuard.
        if ($this->user && $this->user->email) {
            $mail->replyTo($this->user->email, $this->user->getFullName());
        }
        $id = $this->ref . '@' . $this->domain;
        $mail->withSwiftMessage(function ($message) use ($id) {
            $message->setId($id);
            $message->getHeaders()->addTextHeader('X-FreeScout-Mail-Type', 'user.notification');
            $message->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
            $message->getHeaders()->addTextHeader('X-Auto-Response-Suppress', 'All');
        });
        return $mail;
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests;

use Modules\ClosureReply\Services\Clock;
use Modules\ClosureReply\Services\ClosedNotices;
use Modules\ClosureReply\Services\Settings;

abstract class TestCase extends \FreeScoutModules\Harness\TestCase
{
    const TZ = 'America/Edmonton';

    private $saved_timezone;
    private $saved_queue;

    protected function setUp(): void
    {
        parent::setUp();
        // Core caches customer and mailbox lookups. Keep that in memory so ids
        // reused after migrate:fresh never return stale rows.
        config(['cache.default' => 'array']);
        \Cache::flush();
        $this->saved_timezone = config('app.timezone');
        $this->saved_queue = config('queue.default');
        config(['app.timezone' => self::TZ]);
        Clock::reset();
        ClosedNotices::reset();
    }

    protected function tearDown(): void
    {
        config(['app.timezone' => $this->saved_timezone, 'queue.default' => $this->saved_queue]);
        Clock::reset();
        ClosedNotices::reset();
        parent::tearDown();
    }

    /** Freeze the module clock at a local Edmonton wall-clock time. */
    protected function clockAt($local)
    {
        Clock::freeze((new \DateTimeImmutable($local, new \DateTimeZone(self::TZ)))->getTimestamp());
    }

    protected function ts($local)
    {
        return (new \DateTimeImmutable($local, new \DateTimeZone(self::TZ)))->getTimestamp();
    }

    protected function utc($utc)
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->getTimestamp();
    }

    /** Valid settings input with the firm's defaults; override any key. */
    protected function input(array $over = [])
    {
        $hours = [];
        for ($d = 1; $d <= 7; $d++) {
            $hours[$d] = ['open' => $d <= 5 ? '1' : '', 'from' => '10:00', 'to' => '16:00'];
        }
        return array_merge([
            'enabled' => '1',
            'closures' => [
                ['start' => '2026-12-24', 'end' => '2027-01-05', 'label' => 'Winter break'],
            ],
            'hours_enabled' => '1',
            'hours' => $hours,
            'subject' => 'Closed until {reopen_date}',
            'body' => '<p>Hi {customer_first_name}, {mailbox_name} is closed for {closure_label}. We reopen {reopen_date}.</p>',
        ], $over);
    }

    protected function configure($mailbox, array $over = [])
    {
        $errors = Settings::save($mailbox->id, $this->input($over));
        $this->assertSame([], $errors);
        ClosedNotices::reset();
        return $mailbox;
    }

    protected function enableCoreAutoReply($mailbox, $subject = 'Core auto reply', $message = '<p>We got your message.</p>')
    {
        $mailbox->auto_reply_enabled = true;
        $mailbox->auto_reply_subject = $subject;
        $mailbox->auto_reply_message = $message;
        $mailbox->save();
        return $mailbox;
    }

    /**
     * An email from a customer, saved the way core's FetchEmails saves it
     * (FetchEmails::saveCustomerThread fires core's event and hooks). Only the
     * IMAP read is skipped.
     */
    protected function receive($mailbox, $from, $subject = 'Question', $headers = '', $is_bounce = false, $prev_thread = null)
    {
        $message_id = uniqid('in-', true) . '@example.test';
        $raw = "From: {$from}\r\nTo: {$mailbox->email}\r\nSubject: {$subject}\r\nMessage-ID: <{$message_id}>\r\n" . $headers;
        $fetch = new \App\Console\Commands\FetchEmails();
        $fetch->saveCustomerThread($mailbox, $message_id, $prev_thread, $from, [$mailbox->email], [], [],
            $subject, '<p>Body</p>', [], $raw, now(), $is_bounce);
        $thread = \App\Thread::where('message_id', $message_id)->firstOrFail();
        return $thread->conversation;
    }

    /**
     * Run $fn with queued jobs executed at once and every mail captured in
     * memory. Core's mail jobs reconfigure the mailer from the mailbox and fire
     * mail.reapply_mail_config right after; the in-memory mailer is put back
     * each time, so nothing can leave the box.
     *
     * @return \Swift_Message[] messages sent to anyone
     */
    protected function capture(callable $fn)
    {
        config(['queue.default' => 'sync']);
        $transport = new \Illuminate\Mail\Transport\ArrayTransport();
        $mailer = new \Illuminate\Mail\Mailer(app('view'), new \Swift_Mailer($transport), app('events'));
        $mailer->alwaysFrom('box@example.test');
        $keep = function () use ($mailer) {
            \Mail::swap($mailer);
        };
        $keep();
        \Eventy::addAction('mail.reapply_mail_config', $keep, 1, 0);
        try {
            $fn();
        } finally {
            \Eventy::removeAction('mail.reapply_mail_config', $keep, 1);
            \App\Misc\Mail::$last_mail_config_hash = '';
            \Mail::clearResolvedInstance('mailer');
            config(['queue.default' => $this->saved_queue]);
        }
        return array_values($transport->messages()->all());
    }

    /** Messages addressed to one email. */
    protected function to(array $messages, $email)
    {
        return array_values(array_filter($messages, function ($m) use ($email) {
            return array_key_exists(strtolower($email), array_change_key_case((array) $m->getTo()));
        }));
    }

    protected function noticeCount($mailbox)
    {
        return \Modules\ClosureReply\Entities\Notice::where('mailbox_id', $mailbox->id)->count();
    }
}

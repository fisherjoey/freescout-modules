<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Services;

use Modules\ClosureReply\Entities\Notice;
use Modules\ClosureReply\Jobs\SendClosedNotice;

/**
 * Deciding and sending closed notices for new conversations.
 *
 * Rule with core's auto-reply: while a mailbox is closed (and this module is
 * on for it), the closed notice replaces core's auto-reply. Core's auto-reply
 * is suppressed for every new conversation in the closed period, also when
 * the closed notice itself is not sent (already sent in this window, or the
 * sender must not get one). While the mailbox is open the module does
 * nothing and core behaves as usual. So at most one auto-reply goes out.
 */
class ClosedNotices
{
    /** @var array conversation id => decision (array) or false, per process */
    private static $decisions = [];

    /** @var array outcome of the last handled conversation, for tests and logs */
    public static $last_outcome = null;

    public static function reset()
    {
        self::$decisions = [];
        self::$last_outcome = null;
    }

    /**
     * Is the conversation's mailbox closed right now, with the module on?
     * Decided once per conversation, so core's filter and the module's own
     * action always agree, even if the clock ticks across a boundary between
     * the two calls.
     *
     * @return array|null ['reopen_at' => ?int, 'label' => string, 'reason' => string, 'config' => array, 'schedule' => Schedule]
     */
    public static function decide($conversation)
    {
        $key = (int) $conversation->id;
        if ($key && array_key_exists($key, self::$decisions)) {
            return self::$decisions[$key] ?: null;
        }
        $decision = null;
        $active = Settings::active($conversation->mailbox_id);
        if ($active) {
            $period = $active['schedule']->closedPeriodAt(Clock::now());
            if ($period) {
                $decision = $period + $active;
            }
        }
        if ($key) {
            if (count(self::$decisions) > 200) {
                self::$decisions = [];
            }
            self::$decisions[$key] = $decision ?: false;
        }
        return $decision;
    }

    /** Core's autoreply.should_send filter. */
    public static function coreMaySend($conversation)
    {
        return self::decide($conversation) === null;
    }

    /**
     * A customer started a new conversation.
     *
     * @return string outcome: inactive, open, skipped:<reason>, no_reopen, duplicate or queued
     */
    public static function handleNew($conversation, $thread = null, $customer = null)
    {
        $outcome = self::process($conversation, $thread, $customer);
        self::$last_outcome = $outcome;
        return $outcome;
    }

    private static function process($conversation, $thread, $customer)
    {
        if (!$conversation || !$conversation->mailbox_id) {
            return 'inactive';
        }
        if (!Settings::active($conversation->mailbox_id)) {
            return 'inactive';
        }
        $decision = self::decide($conversation);
        if (!$decision) {
            return 'open';
        }

        if (!$thread || !$thread->id) {
            $thread = $conversation->threads()->orderBy('id')->first();
        }
        $reason = Guard::reason($conversation, $thread);
        if ($reason) {
            return 'skipped:' . $reason;
        }
        if ($decision['reopen_at'] === null) {
            // Nothing to tell the customer; never send an open-ended notice.
            return 'no_reopen';
        }

        $email = Guard::normaliseEmail($conversation->customer_email);
        $reopen = gmdate('Y-m-d H:i:s', $decision['reopen_at']);
        if (!self::claim($conversation, $email, $reopen)) {
            return 'duplicate';
        }

        $customer = $customer && $customer->id ? $customer : $conversation->customer;
        $mailbox = $conversation->mailbox;
        $values = self::values($decision['schedule'], $decision['reopen_at'], $decision['label'],
            self::safeFirstName($customer ? $customer->getFirstName(true) : ''), $mailbox->name);
        $subject = Template::renderSubject($decision['config']['subject'], $values);
        $body = Template::renderBody($decision['config']['body'], $values);

        SendClosedNotice::dispatch($conversation, $thread, $mailbox, $customer, $subject, $body)
            ->onQueue('emails');

        return 'queued';
    }

    /**
     * Record the notice. False if this address already got one for this window.
     */
    private static function claim($conversation, $email, $reopen)
    {
        $exists = Notice::where('mailbox_id', $conversation->mailbox_id)
            ->where('email', $email)->where('reopen_at', $reopen)->exists();
        if ($exists) {
            return false;
        }
        try {
            Notice::create([
                'mailbox_id' => $conversation->mailbox_id,
                'email' => $email,
                'reopen_at' => $reopen,
                'conversation_id' => $conversation->id,
                'created_at' => gmdate('Y-m-d H:i:s', Clock::now()),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Another worker inserted the same row first.
            if ((string) $e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
        return true;
    }

    /** The template variables. */
    /**
     * The first name is parsed from whatever display name the sender chose, and core
     * treats everything after a comma as the first name, so it can carry a whole
     * sentence and a link. Use it only when it is one short plain word; otherwise
     * greet with "there" ("Hello there,").
     */
    public static function safeFirstName($name)
    {
        $name = trim((string) $name);
        if ($name !== '' && mb_strlen($name) <= 30 && preg_match("/^\\p{L}[\\p{L}'\\x{2019}-]*$/u", $name)) {
            return $name;
        }
        return 'there';
    }

    public static function values(Schedule $schedule, $reopen_at, $label, $first_name, $mailbox_name)
    {
        return [
            'reopen_date' => $reopen_at === null ? '' : $schedule->formatHuman($reopen_at),
            'closure_label' => (string) $label,
            'customer_first_name' => (string) $first_name,
            'mailbox_name' => (string) $mailbox_name,
        ];
    }

    /**
     * What a customer would get at $ts with this configuration (settings preview).
     *
     * @return array ['closed' => bool, 'reopen' => ?string, 'subject' => ?string, 'body' => ?string, 'label' => string]
     */
    public static function preview(array $config, Schedule $schedule, $ts, $mailbox_name, $first_name = 'Alex')
    {
        $period = $schedule->closedPeriodAt($ts);
        if (!$period) {
            return ['closed' => false, 'reopen' => null, 'subject' => null, 'body' => null, 'label' => ''];
        }
        $values = self::values($schedule, $period['reopen_at'], $period['label'], $first_name, $mailbox_name);
        return [
            'closed' => true,
            'reopen' => $period['reopen_at'] === null ? null : $schedule->formatHuman($period['reopen_at']),
            'subject' => Template::renderSubject($config['subject'], $values),
            'body' => Template::renderBody($config['body'], $values),
            'label' => $period['label'],
        ];
    }
}

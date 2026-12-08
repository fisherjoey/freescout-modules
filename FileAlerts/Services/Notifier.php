<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Services;

use App\Notifications\WebsiteNotification;
use App\Subscription;
use App\Thread;
use Carbon\Carbon;
use Modules\FileAlerts\Jobs\SendAlertEmail;

/**
 * Delivery through FreeScout's own notification path.
 *
 * The bell entry is a core WebsiteNotification row (the notifications table
 * the bell menu reads), tied to a conversation the person can open, with the
 * alert in its data. The web_notification.header filter shows the alert's
 * own wording for it. Emails are queued jobs on core's "emails" queue that
 * send a core-style mailable and write core's send log.
 */
class Notifier
{
    /** Subscription events (email medium): "a file I can take lands in a pool" and "my daily list". */
    const EVENT_POOL = 150;
    const EVENT_DIGEST = 151;

    public static function wantsEmail($user, $event)
    {
        return $user && Subscription::where('user_id', $user->id)
            ->where('medium', Subscription::MEDIUM_EMAIL)
            ->where('event', $event)
            ->exists();
    }

    /**
     * When an email may go out: null for now, or the end of the quiet hours.
     * Quiet hours are read in their own time zone and may run past midnight.
     */
    public static function sendAt(?Carbon $now = null)
    {
        $now = $now ?: Clock::now();
        $start = Settings::quietStart();
        $end = Settings::quietEnd();
        if ($start === $end) {
            return null;
        }
        $local = $now->copy()->setTimezone(Settings::quietTimezone());
        $m = (int) $local->format('G') * 60 + (int) $local->format('i');
        $s = self::minutes($start);
        $e = self::minutes($end);
        $quiet = $s < $e ? ($m >= $s && $m < $e) : ($m >= $s || $m < $e);
        if (!$quiet) {
            return null;
        }
        $until = $local->copy()->setTime(intdiv($e, 60), $e % 60, 0);
        if ($until->lessThanOrEqualTo($local)) {
            $until->addDay();
        }
        return $until->setTimezone('UTC');
    }

    private static function minutes($hhmm)
    {
        [$h, $m] = explode(':', $hhmm);
        return (int) $h * 60 + (int) $m;
    }

    /** The newest published thread of a conversation: what the bell entry hangs on. */
    public static function anchorThread($conversation)
    {
        if (!$conversation) {
            return null;
        }
        return Thread::where('conversation_id', $conversation->id)
            ->where('state', Thread::STATE_PUBLISHED)
            ->orderBy('id', 'desc')->first();
    }

    /**
     * Put an entry in the person's bell. It needs a conversation they can
     * open, because core's bell only lists conversation notifications and
     * hides any the reader cannot open. Returns whether one was queued.
     */
    public static function bell($user, $conversation, array $data)
    {
        if (!$user || !$conversation || !$user->can('view', $conversation)) {
            return false;
        }
        $thread = self::anchorThread($conversation);
        if (!$thread) {
            return false;
        }
        \Notification::send([$user], new WebsiteNotification($conversation, $thread, ['filealerts' => $data]));
        return true;
    }

    /** Outcomes of email(). */
    const QUEUED = 'queued';
    const QUIET = 'quiet';
    const HELD = 'held';
    const NO_MAILBOX = 'no_mailbox';
    const NO_ADDRESS = 'no_address';
    const HELD_TOO_LONG = 'no_room';

    /**
     * Queue one alert email through the sending mailbox (Settings::sendingMailbox).
     * It waits for the end of the quiet hours when needed, and for the next
     * day when the mailbox has reached its daily limit. With no mailbox that
     * can send, nothing is queued and NO_MAILBOX comes back (never an
     * exception): the caller's bell entry still stands.
     */
    public static function email($kind, $user, array $payload)
    {
        if (!$user || !$user->email) {
            return self::NO_ADDRESS;
        }
        $mailbox = Settings::sendingMailbox();
        if (!$mailbox) {
            return self::NO_MAILBOX;
        }
        $now = Clock::now();
        // When it may leave: after the quiet hours, then on the first day
        // whose count for this mailbox is still under the cap.
        $start = self::sendAt($now) ?: $now;
        $leaves = self::reserve($mailbox->id, $start);
        if (!$leaves) {
            return self::HELD_TOO_LONG;
        }
        $job = new SendAlertEmail($kind, (int) $user->id, $payload, (int) $mailbox->id);
        if ($leaves->greaterThan($now)) {
            $job->delay($leaves);
        }
        dispatch($job->onQueue('emails'));
        if (self::dayKey($leaves) !== self::dayKey($start)) {
            return self::HELD;
        }
        return $start->greaterThan($now) ? self::QUIET : self::QUEUED;
    }

    /** The day an email is counted on: its local date in the instance time zone. */
    public static function dayKey(Carbon $at)
    {
        return $at->copy()->setTimezone(config('app.timezone'))->format('Y-m-d');
    }

    /**
     * Count one email against the mailbox's daily limit on the day it leaves.
     * $start is the earliest moment it may go (quiet hours already applied).
     * The count is raised with a single conditional UPDATE (sent < cap), so
     * two requests can never both take the last slot. When the day is full,
     * the email moves to the next day at the end of the quiet hours (07:00 by
     * default) and that day is tried. Returns when it leaves, or null if no
     * day in the next year has room.
     */
    public static function reserve($mailbox_id, Carbon $start)
    {
        $cap = Settings::dailyCap();
        $at = $start->copy();
        for ($i = 0; $i < 400; $i++) {
            $key = ['mailbox_id' => (int) $mailbox_id, 'day' => self::dayKey($at)];
            if (!\DB::table('fa_mail_counts')->where($key)->exists()) {
                try {
                    \DB::table('fa_mail_counts')->insert($key + ['sent' => 0]);
                } catch (\Illuminate\Database\QueryException $e) {
                    // Another request made the row first.
                }
            }
            $taken = \DB::table('fa_mail_counts')->where($key)->where('sent', '<', $cap)->increment('sent');
            if ($taken) {
                return $at;
            }
            $at = self::nextMorning($at);
        }
        return null;
    }

    /** The start of sending hours on the day after $at: the end of the quiet hours, in their time zone. */
    public static function nextMorning(Carbon $at)
    {
        [$h, $m] = explode(':', Settings::quietEnd());
        return $at->copy()->setTimezone(Settings::quietTimezone())->addDay()->setTime((int) $h, (int) $m, 0)->setTimezone('UTC');
    }

    /** Old counter rows are not needed. */
    public static function pruneCounts()
    {
        if (Bridge::has('fa_mail_counts')) {
            \DB::table('fa_mail_counts')->where('day', '<', Clock::now()->subDays(7)->format('Y-m-d'))->delete();
        }
    }

    /** The bell header for one of this module's entries, as escaped HTML; null for anything else. */
    public static function header(array $web_notification_data)
    {
        $fa = $web_notification_data['data']['filealerts'] ?? null;
        if (!is_array($fa) || empty($fa['type'])) {
            return null;
        }
        if ($fa['type'] === 'pool') {
            $text = Text::t('A file is ready for you: :client, :stage', [
                'client' => (string) ($fa['client'] ?? ''), 'stage' => (string) ($fa['stage'] ?? ''),
            ]);
        } elseif ($fa['type'] === 'digest') {
            $text = Text::t('Your files today: :late late, :due due soon, :stuck stuck', [
                'late' => (int) ($fa['late'] ?? 0), 'due' => (int) ($fa['due_soon'] ?? 0), 'stuck' => (int) ($fa['stuck'] ?? 0),
            ]);
        } else {
            return null;
        }
        return '<strong>' . e($text) . '</strong>';
    }
}

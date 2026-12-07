<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Services;

use App\Conversation;
use Modules\TicketNumber\Entities\MailboxSetting;
use Modules\TicketNumber\Entities\Reference;

/**
 * Issues per-mailbox ticket references and manages the per-mailbox settings.
 *
 * Core's own conversations.number is never read for issuing and never written.
 */
class TicketNumbers
{
    /** Highest "next number" an admin may set. Fits an unsigned INT with room to spare. */
    const MAX_NUMBER = 999999999;

    /** How many sequence numbers to skip past a rendered reference that already exists. */
    const MAX_COLLISION_SKIPS = 50;

    /** @var callable|null returns a \DateTimeInterface; tests replace it. */
    public static $clock = null;

    /** @var array conversation id => reference string|false */
    protected static $cache = [];

    public static function now()
    {
        if (self::$clock) {
            return call_user_func(self::$clock);
        }
        return now();
    }

    public static function clearCache()
    {
        self::$cache = [];
    }

    public static function settings($mailbox_id)
    {
        return MailboxSetting::find((int) $mailbox_id);
    }

    /**
     * The reference shown for a conversation, or null if it has none
     * (created before the mailbox had a format, or while the module was off).
     */
    public static function referenceFor($conversation)
    {
        if (!$conversation || !$conversation->id) {
            return null;
        }
        $id = (int) $conversation->id;
        if (!array_key_exists($id, self::$cache)) {
            $ref = Reference::where('conversation_id', $id)->value('reference');
            self::$cache[$id] = $ref === null ? false : (string) $ref;
        }
        return self::$cache[$id] === false ? null : self::$cache[$id];
    }

    /**
     * Fill the cache for many conversations with one query, so a conversations
     * table does not run one query per row.
     */
    public static function preload($conversations)
    {
        $ids = [];
        foreach ($conversations ?: [] as $conversation) {
            if ($conversation && $conversation->id && !array_key_exists((int) $conversation->id, self::$cache)) {
                $ids[] = (int) $conversation->id;
            }
        }
        if (!$ids) {
            return;
        }
        $refs = Reference::whereIn('conversation_id', $ids)->pluck('reference', 'conversation_id')->all();
        foreach ($ids as $id) {
            self::$cache[$id] = isset($refs[$id]) ? (string) $refs[$id] : false;
        }
    }

    /**
     * The number the next new conversation in this mailbox would get.
     */
    public static function effectiveNextNumber($mailbox_id)
    {
        $setting = self::settings($mailbox_id);
        $next = $setting ? (int) $setting->next_number : 1;
        $max = (int) Reference::where('mailbox_id', (int) $mailbox_id)->max('number');
        return max($next, $max + 1, 1);
    }

    /**
     * What the next reference in this mailbox would look like, for the settings
     * page preview. Null if the mailbox has no valid format.
     */
    public static function preview($mailbox_id, $format = null)
    {
        if ($format === null) {
            $setting = self::settings($mailbox_id);
            $format = $setting ? $setting->format : null;
        }
        if (!$format || !Formatter::isValid($format)) {
            return null;
        }
        try {
            return Formatter::render($format, self::effectiveNextNumber($mailbox_id), (int) $mailbox_id, self::now());
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }

    /**
     * Save a mailbox's settings. Returns a list of errors; nothing is saved if
     * there are any.
     *
     * @param array $input format, next_number (optional), customer_subject, match_subject
     */
    public static function saveSettings($mailbox_id, array $input)
    {
        $mailbox_id = (int) $mailbox_id;
        $format = trim((string) ($input['format'] ?? ''));
        $errors = [];
        if ($format !== '') {
            $errors = Formatter::validate($format);
        }

        $next_raw = trim((string) ($input['next_number'] ?? ''));
        $next = null;
        if ($next_raw !== '') {
            if (!preg_match('/^\d{1,10}\z/', $next_raw)) {
                $errors[] = 'The next number must be a whole number.';
            } else {
                $next = (int) $next_raw;
            }
        }
        if ($errors) {
            return $errors;
        }

        return \DB::transaction(function () use ($mailbox_id, $format, $next, $input) {
            $setting = MailboxSetting::where('mailbox_id', $mailbox_id)->lockForUpdate()->first();
            if (!$setting) {
                $setting = new MailboxSetting();
                $setting->mailbox_id = $mailbox_id;
                $setting->next_number = 1;
            }

            if ($next !== null) {
                $err = self::checkNextNumber($mailbox_id, $setting, $next);
                if ($err) {
                    return [$err];
                }
                $setting->next_number = $next;
            }

            if ($format !== '') {
                // Make sure the next reference renders (length limits).
                try {
                    Formatter::render($format, max((int) $setting->next_number, 1), $mailbox_id, self::now());
                } catch (\InvalidArgumentException $e) {
                    return [$e->getMessage()];
                }
            }

            $setting->format = $format === '' ? null : $format;
            $setting->customer_subject = !empty($input['customer_subject']);
            $setting->match_subject = !empty($input['match_subject']);
            $setting->save();

            return [];
        });
    }

    /**
     * Raise the next number. It may only go up, never below a number already
     * issued in this mailbox, so it can never produce a duplicate.
     * Returns an error string or null.
     */
    protected static function checkNextNumber($mailbox_id, MailboxSetting $setting, $next)
    {
        if ($next > self::MAX_NUMBER) {
            return 'The next number cannot be higher than ' . self::MAX_NUMBER . '.';
        }
        $current = max((int) $setting->next_number, 1);
        $max = (int) Reference::where('mailbox_id', $mailbox_id)->max('number');
        $floor = max($current, $max + 1);
        if ($next < $floor) {
            return 'The next number can only be raised. It is ' . $floor . ' now.';
        }
        return null;
    }

    /**
     * Issue a reference to a conversation if its mailbox has a format and it has
     * none yet. Safe to call more than once.
     */
    public static function assign(Conversation $conversation)
    {
        if (!$conversation->id || !$conversation->mailbox_id) {
            return null;
        }
        $existing = Reference::find($conversation->id);
        if ($existing) {
            return $existing;
        }

        $reference = \DB::transaction(function () use ($conversation) {
            // The settings row is the per-mailbox lock: concurrent issuers queue here.
            $setting = MailboxSetting::where('mailbox_id', $conversation->mailbox_id)->lockForUpdate()->first();
            if (!$setting || !$setting->isActive()) {
                return null;
            }
            $existing = Reference::find($conversation->id);
            if ($existing) {
                return $existing;
            }

            $max = (int) Reference::where('mailbox_id', $setting->mailbox_id)->max('number');
            $number = max((int) $setting->next_number, $max + 1, 1);
            $now = self::now();

            // A format change could make a new number render to an old reference
            // ("A{number}" then "A1{number}"). Skip forward past any such clash.
            $text = null;
            for ($i = 0; $i < self::MAX_COLLISION_SKIPS; $i++) {
                $candidate = Formatter::render($setting->format, $number, $setting->mailbox_id, $now);
                if (!Reference::where('mailbox_id', $setting->mailbox_id)->where('reference', $candidate)->exists()) {
                    $text = $candidate;
                    break;
                }
                $number++;
            }
            if ($text === null) {
                throw new \RuntimeException('Could not find a free reference for mailbox ' . $setting->mailbox_id);
            }

            // Unique indexes on (mailbox_id, number) and (mailbox_id, reference)
            // back this up at the database level.
            $ref = new Reference();
            $ref->conversation_id = $conversation->id;
            $ref->mailbox_id = $setting->mailbox_id;
            $ref->number = $number;
            $ref->reference = $text;
            $ref->created_at = $now;
            $ref->save();

            $setting->next_number = $number + 1;
            $setting->save();

            return $ref;
        });

        unset(self::$cache[(int) $conversation->id]);

        return $reference;
    }

    /**
     * Model hook: a conversation was created, or a draft was published.
     * Drafts get a reference only when they are published, so discarded drafts
     * do not use up numbers.
     */
    public static function onSaved(Conversation $conversation)
    {
        if ((int) $conversation->state !== Conversation::STATE_PUBLISHED) {
            return;
        }
        if (!$conversation->wasRecentlyCreated && !$conversation->wasChanged('state')) {
            return;
        }
        try {
            self::assign($conversation);
        } catch (\Throwable $e) {
            // Never block core from saving a conversation over a reference.
            \Log::error('TicketNumber: could not issue a reference for conversation ' . $conversation->id . ': ' . $e->getMessage());
        }
    }

    /**
     * Core deletes conversations forever with bulk queries (no model events),
     * so this runs from the conversations.before_delete_forever hook.
     * The numbers are not reused: next_number has already moved past them.
     */
    public static function onDeletedForever($conversation_ids)
    {
        $ids = array_map('intval', (array) $conversation_ids);
        if ($ids) {
            Reference::whereIn('conversation_id', $ids)->delete();
            self::clearCache();
        }
    }

    /**
     * Core deletes a mailbox's conversations in bulk. Drop the settings and any
     * references whose conversation no longer exists. References of
     * conversations that moved to another mailbox stay.
     */
    public static function onMailboxDeleted($mailbox_id)
    {
        MailboxSetting::where('mailbox_id', (int) $mailbox_id)->delete();
        Reference::where('mailbox_id', (int) $mailbox_id)
            ->whereNotIn('conversation_id', Conversation::select('id'))
            ->delete();
        self::clearCache();
    }
}

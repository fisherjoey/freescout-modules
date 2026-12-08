<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Services;

use Carbon\Carbon;
use Modules\ClientFiles\Entities\ClientFile;

/**
 * Away and vacation.
 *
 * A record covers a date range (both days included) and names a delegate.
 * When the range starts, the person's open files go to the delegate; each
 * file remembers who it goes back to (away_original_owner_id) and which
 * record moved it (away_id). When the range ends, or the record is cleared,
 * files the delegate still owns under that record go back to the person,
 * if they are active and can open the file. A file whose owner changed in
 * the meantime (a stage move, Take file, Release) is not moved back.
 *
 * Every hand-over and hand-back is an automatic assignment, so it runs under
 * the same counter-row lock as the other picks (Assigner::locked).
 */
class Away
{
    /** Longest away period, in days. */
    const MAX_DAYS = 366;

    /** Furthest start date from today, in days. */
    const MAX_AHEAD = 365;

    // Who is away

    /** Records not ended whose range includes today: [user_id => record]. */
    public static function current()
    {
        $today = DueDates::today()->format('Y-m-d');
        $out = [];
        foreach (\DB::table('cf_away')->whereNull('ended_at')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)
            ->orderBy('id')->get() as $r) {
            $out[(int) $r->user_id] = $r;
        }
        return $out;
    }

    /** The record that makes $user_id away today, or null. */
    public static function of($user_id)
    {
        return self::current()[(int) $user_id] ?? null;
    }

    /** The person's record that has not ended (today's or a planned one), or null. */
    public static function openRecordOf($user_id)
    {
        return \DB::table('cf_away')->where('user_id', (int) $user_id)->whereNull('ended_at')->orderBy('id', 'desc')->first();
    }

    /** Every record that has not ended, soonest first. */
    public static function openRecords()
    {
        return \DB::table('cf_away')->whereNull('ended_at')->orderBy('starts_on')->orderBy('id')->get();
    }

    public static function find($id)
    {
        return \DB::table('cf_away')->where('id', (int) $id)->first();
    }

    /** "Away until Dec 29". Plain text, escape on output. */
    public static function untilText($record)
    {
        return __('Away until :date', ['date' => DueDates::short(Carbon::parse($record->ends_on))]);
    }

    /** "away until Dec 29" for history lines (not translated, like the rest of the history). */
    protected static function until($record)
    {
        return 'away until ' . Carbon::parse($record->ends_on)->format('M j');
    }

    // Setting and clearing

    /**
     * Mark $user away from $starts to $ends (Y-m-d strings) with $delegate.
     * Any open record of the person is cleared first. When the range has
     * started, files are handed over at once. Throws DomainException with a
     * plain message when something is not right.
     */
    public static function set($user, $starts, $ends, $delegate, $actor)
    {
        [$from, $to] = self::parseRange($starts, $ends);
        if (!$user || (int) $user->status !== \App\User::STATUS_ACTIVE) {
            throw new \DomainException('Only an active person can be marked away.');
        }
        if (!$delegate || (int) $delegate->status !== \App\User::STATUS_ACTIVE) {
            throw new \DomainException('Pick an active person to look after the files.');
        }
        if ((int) $delegate->id === (int) $user->id) {
            throw new \DomainException('Pick someone else to look after the files.');
        }
        $clash = \DB::table('cf_away')->where('user_id', $delegate->id)->whereNull('ended_at')
            ->where('starts_on', '<=', $to->format('Y-m-d'))->where('ends_on', '>=', $from->format('Y-m-d'))->first();
        if ($clash) {
            throw new \DomainException($delegate->getFullName() . ' is away then too (' . Carbon::parse($clash->starts_on)->format('M j')
                . ' to ' . Carbon::parse($clash->ends_on)->format('M j') . '). Pick someone else.');
        }
        if (\DB::table('cf_away')->whereNull('ended_at')->where('delegate_user_id', $user->id)
            ->where('starts_on', '<=', $to->format('Y-m-d'))->where('ends_on', '>=', $from->format('Y-m-d'))->exists()) {
            throw new \DomainException($user->getFullName() . ' is looking after someone else\'s files then. Change that first.');
        }
        $today = DueDates::today();
        if ($from->lte($today)) {
            $blocked = self::filesDelegateCannotOpen($user, $delegate);
            if ($blocked) {
                throw new \DomainException($delegate->getFullName() . ' cannot open ' . count($blocked) . ' of '
                    . $user->getFullName() . "'s open files. Pick someone who has access to the same mailboxes.");
            }
        }

        // Lock the person's row so a double submit cannot leave two open records:
        // the second request waits here and then finds the first one's record.
        [$id, $old] = \DB::transaction(function () use ($user, $from, $to, $delegate, $actor) {
            \DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $old = self::openRecordOf($user->id);
            $id = \DB::table('cf_away')->insertGetId([
                'user_id' => $user->id, 'delegate_user_id' => $delegate->id,
                'starts_on' => $from->format('Y-m-d'), 'ends_on' => $to->format('Y-m-d'),
                'created_by_user_id' => $actor ? $actor->id : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return [$id, $old];
        });
        // The previous record ends first (its files come back), then the new one starts.
        if ($old) {
            self::finish($old, $actor, true);
        }
        $moved = 0;
        if ($from->lte(DueDates::today())) {
            $moved = self::start(self::find($id), $actor);
        }
        return ['record' => self::find($id), 'moved' => $moved];
    }

    /** Clear a record now: files handed over under it go back at once. Returns how many went back. */
    public static function clear($record, $actor)
    {
        if ($record->ended_at) {
            return 0;
        }
        return self::finish($record, $actor, true);
    }

    /**
     * Start records whose range has begun and end records whose range is
     * over. Every period that is over ends before any period starts, so a
     * person coming back gets their files before their delegate's own away
     * period hands the delegate's files on. Each file moves in its own short
     * transaction. Run every 15 minutes by the scheduler and when the board
     * loads. Returns ['started' => n, 'ended' => n].
     */
    public static function sync()
    {
        $today = DueDates::today()->format('Y-m-d');
        $ended = 0;
        foreach (\DB::table('cf_away')->whereNull('ended_at')->where('ends_on', '<', $today)->orderBy('ends_on')->orderBy('id')->get() as $r) {
            self::finish($r, null, false);
            $ended++;
        }
        $started = 0;
        foreach (\DB::table('cf_away')->whereNull('ended_at')->whereNull('started_at')->where('starts_on', '<=', $today)
            ->where('ends_on', '>=', $today)->orderBy('starts_on')->orderBy('id')->get() as $r) {
            self::start($r, null);
            $started++;
        }
        return ['started' => $started, 'ended' => $ended];
    }

    /** The person's started, not ended record, or null. */
    protected static function activeRecordOf($user_id)
    {
        return \DB::table('cf_away')->where('user_id', (int) $user_id)->whereNotNull('started_at')->whereNull('ended_at')
            ->orderBy('id', 'desc')->first();
    }

    /**
     * Who should hold a file whose true owner is $owner_id right now: the
     * owner if they are not away, otherwise whoever covers for them (and so
     * on down the chain, never someone who is away). Returns
     * [user_id, the away record that makes that person hold it, or null].
     */
    protected static function holderFor($owner_id)
    {
        $who = (int) $owner_id;
        $rec = null;
        $seen = [$who => true];
        while ($r = self::activeRecordOf($who)) {
            $rec = $r;
            $who = (int) $r->delegate_user_id;
            if (isset($seen[$who])) {
                break;
            }
            $seen[$who] = true;
        }
        return [$who, $rec];
    }

    /**
     * Hand the person's open files to the delegate. A file the person holds
     * for someone else keeps its true owner, so it can find its way back.
     * Returns how many moved.
     */
    public static function start($record, $actor)
    {
        $claimed = \DB::table('cf_away')->where('id', $record->id)->whereNull('started_at')->whereNull('ended_at')
            ->update(['started_at' => now(), 'updated_at' => now()]);
        if (!$claimed) {
            return 0; // another run started it
        }
        $user = \App\User::find($record->user_id);
        $delegate = \App\User::find($record->delegate_user_id);
        $name = $user ? $user->getFullName() : 'User #' . $record->user_id;
        $moved = 0;
        foreach (ClientFile::where('owner_user_id', $record->user_id)->whereNull('closed_at')->orderBy('id')->get() as $file) {
            $reason = $delegate ? self::cannotTake($delegate, $file) : 'they no longer exist';
            if ($reason !== null) {
                FileService::log($file, $actor, 'Not handed over while ' . $name . ' is ' . self::until($record) . ': '
                    . ($delegate ? $delegate->getFullName() : 'the delegate') . ' ' . $reason);
                continue;
            }
            $original = (int) $record->user_id;
            if ($file->away_id && $file->away_original_owner_id) {
                $holding = self::find($file->away_id);
                if ($holding && !$holding->ended_at && (int) $holding->delegate_user_id === (int) $record->user_id) {
                    $original = (int) $file->away_original_owner_id;
                }
            }
            self::moveOwner($file, $delegate, $actor, ['away_original_owner_id' => $original, 'away_id' => $record->id], false);
            FileService::log($file, $actor, 'Handed to ' . $delegate->getFullName() . ' while ' . $name . ' is ' . self::until($record));
            $moved++;
        }
        return $moved;
    }

    /**
     * End a record. Every open file it holds, or whose true owner is this
     * person, goes to whoever should hold it now (see holderFor): back to
     * the true owner when they are not away, else to the person covering for
     * them. A file whose owner changed meanwhile, or that is completed, only
     * loses its markers. Returns how many files moved.
     */
    protected static function finish($record, $actor, $early)
    {
        $done = \DB::table('cf_away')->where('id', $record->id)->whereNull('ended_at')->update(['ended_at' => now(), 'updated_at' => now()]);
        if (!$done) {
            return 0;
        }
        $files = ClientFile::where('away_id', $record->id)
            ->orWhere(function ($q) use ($record) {
                $q->where('away_original_owner_id', $record->user_id)->whereNotNull('away_id');
            })->orderBy('id')->get();
        $back = 0;
        foreach ($files as $file) {
            $holding = $file->away_id ? self::find($file->away_id) : null;
            $expected = $holding ? (int) $holding->delegate_user_id : null;
            if ($file->closed_at || !$expected || (int) $file->owner_user_id !== $expected) {
                self::clearMarkers($file);
                continue;
            }
            $original_id = (int) ($file->away_original_owner_id ?: $record->user_id);
            [$target_id, $via] = self::holderFor($original_id);
            if ($target_id === (int) $file->owner_user_id) {
                // Already with the right person (who now holds it under another record).
                \DB::table('cf_files')->where('id', $file->id)->update($via
                    ? ['away_original_owner_id' => $original_id, 'away_id' => $via->id]
                    : ['away_original_owner_id' => null, 'away_id' => null]);
                continue;
            }
            $target = \App\User::find($target_id);
            $is_owner = $target_id === $original_id;
            $reason = !$target ? 'no longer exists' : ($is_owner ? self::cannotTakeBack($target, $file) : self::cannotTake($target, $file));
            $owner = \App\User::find($original_id);
            $owner_name = $owner ? $owner->getFullName() : 'User #' . $original_id;
            if ($reason !== null) {
                $holder = \App\User::find($file->owner_user_id);
                FileService::log($file, $actor, 'Stays with ' . ($holder ? $holder->getFullName() : 'the delegate') . ': '
                    . ($target ? $target->getFullName() : 'User #' . $target_id) . ' ' . $reason);
                self::clearMarkers($file);
                continue;
            }
            self::moveOwner($file, $target, $actor, $via
                ? ['away_original_owner_id' => $original_id, 'away_id' => $via->id]
                : ['away_original_owner_id' => null, 'away_id' => null], $is_owner);
            if ($is_owner) {
                FileService::log($file, $actor, 'Handed back to ' . $owner_name . ($early ? ' (away cleared)' : ' (back from away)'));
            } else {
                FileService::log($file, $actor, 'Handed to ' . $target->getFullName() . ', who covers for ' . $owner_name
                    . ' while ' . $owner_name . ' is ' . self::until($via));
            }
            $back++;
        }
        return $back;
    }

    protected static function clearMarkers(ClientFile $file)
    {
        \DB::table('cf_files')->where('id', $file->id)->update(['away_original_owner_id' => null, 'away_id' => null]);
    }

    /**
     * Whether the owner can have their file back, judged as it will be once
     * its conversations are assigned to them again: an active person with
     * access to the mailbox of every conversation. A "see only assigned"
     * person qualifies, because the conversations become theirs. Fails
     * closed for anyone inactive or without the mailbox.
     */
    public static function cannotTakeBack($user, ClientFile $file)
    {
        if ((int) $user->status !== \App\User::STATUS_ACTIVE) {
            return 'is not active';
        }
        $mailboxes = $user->isAdmin() ? null : array_map('intval', (array) $user->mailboxesIdsCanView());
        foreach (\App\Conversation::whereIn('id', $file->conversationIds()->all())->get() as $conv) {
            if ($user->can('view', $conv)) {
                continue;
            }
            if ($mailboxes !== null && in_array((int) $conv->mailbox_id, $mailboxes, true) && $user->canSeeOnlyAssignedConversations()) {
                continue;
            }
            return 'cannot open every conversation in this file';
        }
        return null;
    }

    /** Why $user cannot be handed $file, or null. Same rule as every automatic pick. */
    public static function cannotTake($user, ClientFile $file)
    {
        if ((int) $user->status !== \App\User::STATUS_ACTIVE) {
            return 'is not active';
        }
        foreach (\App\Conversation::whereIn('id', $file->conversationIds()->all())->get() as $conv) {
            if (!$user->can('view', $conv)) {
                return 'cannot open every conversation in this file';
            }
        }
        return null;
    }

    /** Open files of $user that $delegate could not take. */
    public static function filesDelegateCannotOpen($user, $delegate)
    {
        $out = [];
        foreach (ClientFile::where('owner_user_id', $user->id)->whereNull('closed_at')->get() as $file) {
            if (self::cannotTake($delegate, $file) !== null) {
                $out[] = $file;
            }
        }
        return $out;
    }

    /**
     * Store the new owner under the assignment lock (one short transaction
     * per file), reassign the conversations, fire the hook. $back: the owner
     * is getting their own file back and passed cannotTakeBack(), so every
     * conversation is assigned to them directly.
     */
    protected static function moveOwner(ClientFile $file, $to, $actor, array $markers, $back)
    {
        $from = $file->owner_user_id;
        Assigner::locked(function ($seq) use ($file, $to, $markers) {
            \DB::table('cf_files')->where('id', $file->id)->update(['owner_user_id' => $to->id] + $markers);
            Assigner::writeSeq((int) $to->id, $seq + 1);
        });
        $file->refresh();
        if ($back) {
            foreach ($file->conversationIds() as $cid) {
                if ($conv = \App\Conversation::find($cid)) {
                    FileService::assign($conv, (int) $to->id, $actor);
                }
            }
        } else {
            FileService::assignAll($file, $actor);
        }
        FileService::ownerChanged($file, $from, $actor);
    }

    // Input

    /** Two 'YYYY-MM-DD' strings to [Carbon, Carbon], or DomainException with a plain message. */
    public static function parseRange($starts, $ends)
    {
        $parse = function ($v) {
            $v = trim((string) $v);
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new \DomainException('Enter both dates, for example ' . DueDates::today()->format('Y-m-d') . '.');
            }
            return Carbon::createFromDate((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
        };
        $from = $parse($starts);
        $to = $parse($ends);
        $today = DueDates::today();
        if ($to->lt($from)) {
            throw new \DomainException('The last day away comes before the first.');
        }
        if ($to->lt($today)) {
            throw new \DomainException('That time is already over.');
        }
        if ($from->gt($today->copy()->addDays(self::MAX_AHEAD))) {
            throw new \DomainException('Start within a year from today.');
        }
        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw new \DomainException('An away period can be at most a year long.');
        }
        return [$from, $to];
    }
}

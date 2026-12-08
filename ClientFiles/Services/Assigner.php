<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Services;

use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;

/**
 * Picks the owner of a file entering a stage.
 *
 * Pool and named stages need no lock. Round robin and least loaded picks run
 * inside a transaction that first locks the "assign" row of cf_counters with
 * SELECT ... FOR UPDATE, read the loads, and store the new owner before the
 * lock is released. A second pick waits for the first, so it sees the first
 * file's new owner when it counts loads.
 */
class Assigner
{
    /** Test hook: called with no arguments right after the lock is taken. */
    public static $afterLock = null;

    /**
     * Work out the owner for $file in $stage, store it on the file row, and
     * return it (null = pool). $file->stage_id should already be $stage.
     */
    public static function assignForStage(ClientFile $file, Stage $stage, $actor = null)
    {
        $mode = $stage->mode();
        if ($stage->prefer_previous_owner) {
            $picked = self::assignPreferred($file, $stage, $actor);
            if ($picked) {
                return $picked;
            }
        }
        if ($mode === Stage::MODE_POOL) {
            self::storeOwner($file, null);
            return null;
        }
        if ($mode === Stage::MODE_NAMED) {
            $named = (int) $stage->owner_user_id;
            if ($away = Away::of($named)) {
                return self::assignForAway($file, $stage, $actor, $away, 'Named person');
            }
            // Unchanged from before modes existed: no eligibility check.
            self::storeOwner($file, $named);
            self::recordAssignment($named);
            return $file->owner_user_id;
        }

        return \DB::transaction(function () use ($file, $stage, $actor, $mode) {
            $seq = self::lockCounter();
            if (self::$afterLock) {
                call_user_func(self::$afterLock);
            }
            $eligible = self::eligibleUsers($stage, $file);
            // People who are away are skipped; the history names them.
            $away = Away::current();
            $skipped = $eligible->filter(function ($u) use ($away) {
                return isset($away[(int) $u->id]);
            })->values();
            $eligible = $eligible->reject(function ($u) use ($away) {
                return isset($away[(int) $u->id]);
            })->values();
            foreach ($skipped as $u) {
                FileService::log($file, $actor, 'Skipped ' . $u->getFullName() . ' (away until '
                    . \Carbon\Carbon::parse($away[(int) $u->id]->ends_on)->format('M j') . ')');
            }
            if (!count($eligible) && count($skipped)) {
                // Everyone in the list who could take it is away: try the first one's delegate.
                $rec = $away[(int) $skipped->first()->id];
                $delegate = \App\User::find($rec->delegate_user_id);
                if ($delegate && !isset($away[(int) $delegate->id]) && Away::cannotTake($delegate, $file) === null) {
                    self::storeOwner($file, (int) $delegate->id);
                    self::writeSeq((int) $delegate->id, $seq + 1);
                    FileService::log($file, $actor, 'Assigned to ' . $delegate->getFullName() . ', who looks after '
                        . $skipped->first()->getFullName() . "'s files");
                    return (int) $delegate->id;
                }
            }
            if (!count($eligible)) {
                self::storeOwner($file, null);
                FileService::log($file, $actor, 'Nobody eligible for ' . strtolower(Stage::$modes[$mode])
                    . ' in "' . $stage->name . '"; left in the pool');
                return null;
            }
            if ($mode === Stage::MODE_ROUND_ROBIN) {
                $pick = self::nextInRotation($stage, $eligible);
                \DB::table('cf_stages')->where('id', $stage->id)->update(['rr_last_user_id' => $pick->id]);
                $stage->rr_last_user_id = $pick->id;
            } else {
                $pick = self::leastLoaded($eligible, $file);
            }
            self::storeOwner($file, (int) $pick->id);
            self::writeSeq((int) $pick->id, $seq + 1);
            FileService::log($file, $actor, 'Assigned to ' . $pick->getFullName() . ' (' . strtolower(Stage::$modes[$mode]) . ')');
            return (int) $pick->id;
        });
    }

    /**
     * "Same preparer as last year": give the file to whoever owned the
     * client's (or household's) most recent completed file when it left this
     * stage. Only when that person is active, can open every conversation in
     * the file and is not excluded (not in a rotation stage's list). Returns
     * the user id, or null when the stage's own mode should run; a person who
     * was found but cannot take it is named in the history.
     */
    public static function assignPreferred(ClientFile $file, Stage $stage, $actor = null)
    {
        $prev_id = self::previousOwnerId($file, $stage);
        if (!$prev_id) {
            return null;
        }
        $user = \App\User::find($prev_id);
        $reason = self::unavailableReason($user, $stage, $file);
        if ($reason !== null) {
            // No name: the earlier file may belong to a household member in a mailbox the reader cannot open.
            FileService::log($file, $actor, "Last year's preparer is not available (" . $reason . '), '
                . self::fallbackText($stage));
            return null;
        }
        return \DB::transaction(function () use ($file, $user, $actor) {
            $seq = self::lockCounter();
            if (self::$afterLock) {
                call_user_func(self::$afterLock);
            }
            self::storeOwner($file, (int) $user->id);
            self::writeSeq((int) $user->id, $seq + 1);
            FileService::log($file, $actor, 'Assigned to ' . $user->getFullName() . " (last year's preparer: they had this client's previous file at this stage)");
            return (int) $user->id;
        });
    }

    /**
     * Owner of the most recent completed file of the customer or their
     * household (other than $file) at the time it left $stage, or null.
     */
    public static function previousOwnerId(ClientFile $file, Stage $stage)
    {
        $customers = Households::relatedCustomerIds($file->customer_id);
        $id = \DB::table('cf_stage_history as h')->join('cf_files as f', 'f.id', '=', 'h.file_id')
            ->whereIn('f.customer_id', $customers)
            ->where('f.id', '!=', $file->id)
            ->whereNotNull('f.closed_at')
            ->where('h.stage_id', $stage->id)
            ->whereNotNull('h.left_at')
            ->whereNotNull('h.owner_user_id')
            ->orderBy('f.closed_at', 'desc')->orderBy('f.id', 'desc')
            ->orderBy('h.left_at', 'desc')->orderBy('h.id', 'desc')
            ->value('h.owner_user_id');
        return $id ? (int) $id : null;
    }

    /** Why $user cannot be handed the file automatically, or null when they can. */
    public static function unavailableReason($user, Stage $stage, ClientFile $file)
    {
        if (!$user || (int) $user->status !== \App\User::STATUS_ACTIVE) {
            return 'their account is not active';
        }
        if ($stage->isRotation() && !in_array((int) $user->id, $stage->userIds(), true)) {
            return "they are not in this stage's list";
        }
        if ($away = Away::of($user->id)) {
            return 'away until ' . \Carbon\Carbon::parse($away->ends_on)->format('M j');
        }
        foreach (\App\Conversation::whereIn('id', $file->conversationIds()->all())->get() as $conv) {
            if (!$user->can('view', $conv)) {
                return 'they cannot open every conversation in this file';
            }
        }
        return null;
    }

    /** What happens instead, for the history line. */
    protected static function fallbackText(Stage $stage)
    {
        switch ($stage->mode()) {
            case Stage::MODE_NAMED:
                return 'given to the named person instead';
            case Stage::MODE_ROUND_ROBIN:
                return 'assigned by round robin instead';
            case Stage::MODE_LEAST_LOADED:
                return 'assigned to the least loaded person instead';
        }
        return 'handed to the pool';
    }

    /**
     * The named person is away: their delegate gets the file when they can
     * open it and are not away themselves; otherwise it stays in the pool.
     */
    protected static function assignForAway(ClientFile $file, Stage $stage, $actor, $away, $who)
    {
        $person = \App\User::find($away->user_id);
        $name = $person ? $person->getFullName() : 'User #' . $away->user_id;
        $until = \Carbon\Carbon::parse($away->ends_on)->format('M j');
        $delegate = \App\User::find($away->delegate_user_id);
        if ($delegate && !Away::of($delegate->id) && Away::cannotTake($delegate, $file) === null) {
            return self::locked(function ($seq) use ($file, $actor, $delegate, $who, $name, $until) {
                self::storeOwner($file, (int) $delegate->id);
                self::writeSeq((int) $delegate->id, $seq + 1);
                FileService::log($file, $actor, $who . ' ' . $name . ' is away until ' . $until . '; given to ' . $delegate->getFullName()
                    . ', who looks after their files');
                return (int) $delegate->id;
            });
        }
        self::storeOwner($file, null);
        FileService::log($file, $actor, $who . ' ' . $name . ' is away until ' . $until . ' and '
            . ($delegate ? $delegate->getFullName() : 'their delegate') . ' cannot take it; left in the pool');
        return null;
    }

    /**
     * Run $fn($seq) inside a transaction holding the "assign" counter row
     * (SELECT ... FOR UPDATE). Every automatic owner change goes through
     * here or through assignForStage, so two never interleave.
     */
    public static function locked(callable $fn)
    {
        return \DB::transaction(function () use ($fn) {
            $seq = self::lockCounter();
            if (self::$afterLock) {
                call_user_func(self::$afterLock);
            }
            return $fn($seq);
        });
    }

    /** Note a manual or named assignment so "assigned longest ago" stays true. */
    public static function recordAssignment($user_id)
    {
        if (!$user_id) {
            return;
        }
        \DB::transaction(function () use ($user_id) {
            $seq = self::lockCounter();
            self::writeSeq((int) $user_id, $seq + 1);
        });
    }

    /**
     * Active users from the stage's list who can open every conversation in the
     * file under core's view rule (mailbox access, and for "see only assigned"
     * users, conversations already assigned to or created by them), ordered by
     * id. So a rotation never hands anyone a conversation they could not open.
     */
    public static function eligibleUsers(Stage $stage, ClientFile $file)
    {
        $ids = $stage->userIds();
        if (!$ids) {
            return collect();
        }
        $users = \App\User::whereIn('id', $ids)->where('status', \App\User::STATUS_ACTIVE)->orderBy('id')->get();
        $conversations = \App\Conversation::whereIn('id', $file->conversationIds()->all())->get();
        return $users->filter(function ($u) use ($conversations) {
            foreach ($conversations as $conv) {
                if (!$u->can('view', $conv)) {
                    return false;
                }
            }
            return true;
        })->values();
    }

    /** The first eligible user after the stage's cursor, wrapping around. */
    public static function nextInRotation(Stage $stage, $eligible)
    {
        $cursor = (int) \DB::table('cf_stages')->where('id', $stage->id)->value('rr_last_user_id');
        foreach ($eligible as $u) {
            if ($u->id > $cursor) {
                return $u;
            }
        }
        return $eligible->first();
    }

    /**
     * Fewest open files owned (not counting $file itself); ties go to who was
     * assigned longest ago, then to the lowest id.
     */
    public static function leastLoaded($eligible, ClientFile $file)
    {
        $ids = $eligible->pluck('id')->all();
        $loads = self::loads($ids, $file->id);
        $seqs = \DB::table('cf_assignees')->whereIn('user_id', $ids)->pluck('last_seq', 'user_id');
        return $eligible->sort(function ($a, $b) use ($loads, $seqs) {
            return [(int) ($loads[$a->id] ?? 0), (int) ($seqs[$a->id] ?? 0), $a->id]
                <=> [(int) ($loads[$b->id] ?? 0), (int) ($seqs[$b->id] ?? 0), $b->id];
        })->first();
    }

    /** Open files owned per user id. */
    public static function loads(array $user_ids, $except_file_id = null)
    {
        $q = \DB::table('cf_files')->whereNull('closed_at')->whereIn('owner_user_id', $user_ids);
        if ($except_file_id) {
            $q->where('id', '!=', $except_file_id);
        }
        return $q->groupBy('owner_user_id')->select('owner_user_id', \DB::raw('count(*) as n'))->pluck('n', 'owner_user_id');
    }

    /** SELECT ... FOR UPDATE on the counter row; returns its value. */
    public static function lockCounter()
    {
        $row = \DB::table('cf_counters')->where('name', 'assign')->lockForUpdate()->first();
        if (!$row) {
            \DB::table('cf_counters')->insert(['name' => 'assign', 'value' => 0]);
            $row = \DB::table('cf_counters')->where('name', 'assign')->lockForUpdate()->first();
        }
        return (int) $row->value;
    }

    public static function writeSeq($user_id, $seq)
    {
        \DB::table('cf_counters')->where('name', 'assign')->update(['value' => $seq]);
        $data = ['last_seq' => $seq, 'last_assigned_at' => now()];
        if (\DB::table('cf_assignees')->where('user_id', $user_id)->exists()) {
            \DB::table('cf_assignees')->where('user_id', $user_id)->update($data);
        } else {
            \DB::table('cf_assignees')->insert(['user_id' => $user_id] + $data);
        }
    }

    protected static function storeOwner(ClientFile $file, $user_id)
    {
        \DB::table('cf_files')->where('id', $file->id)->update(['owner_user_id' => $user_id]);
        $file->owner_user_id = $user_id;
        $file->syncOriginalAttribute('owner_user_id');
    }
}

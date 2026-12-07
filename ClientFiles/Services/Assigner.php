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
        if ($mode === Stage::MODE_POOL) {
            self::storeOwner($file, null);
            return null;
        }
        if ($mode === Stage::MODE_NAMED) {
            // Unchanged from before modes existed: no eligibility check.
            self::storeOwner($file, (int) $stage->owner_user_id);
            self::recordAssignment((int) $stage->owner_user_id);
            return $file->owner_user_id;
        }

        return \DB::transaction(function () use ($file, $stage, $actor, $mode) {
            $seq = self::lockCounter();
            if (self::$afterLock) {
                call_user_func(self::$afterLock);
            }
            $eligible = self::eligibleUsers($stage, $file);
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
    protected static function lockCounter()
    {
        $row = \DB::table('cf_counters')->where('name', 'assign')->lockForUpdate()->first();
        if (!$row) {
            \DB::table('cf_counters')->insert(['name' => 'assign', 'value' => 0]);
            $row = \DB::table('cf_counters')->where('name', 'assign')->lockForUpdate()->first();
        }
        return (int) $row->value;
    }

    protected static function writeSeq($user_id, $seq)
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

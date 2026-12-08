<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Services;

use App\User;
use Modules\FileAlerts\Jobs\SendAlertEmail;

/**
 * Feature A: when a file lands unassigned in a pool stage, tell the people
 * who could take it.
 *
 * Who: the stage's own list (cf_stage_users) when it has one, otherwise every
 * active user; in both cases only people who can open every conversation in
 * the file (Client files' own access rule), and never the person who moved
 * it. Each person hears about a given file at most once an hour.
 */
class PoolAlerts
{
    const POOL = 'pool';

    /**
     * A file entered $stage (Client files fired file_opened or stage_changed).
     * Reads the file again from the database, so only the outcome counts:
     * it must still be open, in that stage, unassigned, and the stage a pool.
     *
     * @return int[] ids of the people alerted
     */
    public static function fileEntered($file, $stage = null, $actor = null)
    {
        if (!Settings::poolEnabled() || !Bridge::ready()) {
            return [];
        }
        $file = Bridge::file(is_object($file) ? $file->id : $file);
        if (!$file || $file->closed_at || $file->owner_user_id) {
            return [];
        }
        if ($stage && (int) (is_object($stage) ? $stage->id : $stage) !== (int) $file->stage_id) {
            // The file has already moved on.
            return [];
        }
        $stage = Bridge::stage($file->stage_id);
        if (!$stage || $stage->is_final || Bridge::mode($stage) !== self::POOL) {
            return [];
        }

        $alerted = [];
        $conversation = self::newestConversation($file);
        $client = self::clientName($file);
        foreach (self::recipients($file, $stage, $actor) as $user) {
            if (!self::claim($file->id, $user->id)) {
                continue;
            }
            Notifier::bell($user, $conversation, [
                'type' => 'pool', 'file_id' => (int) $file->id, 'stage_id' => (int) $stage->id,
                'client' => $client, 'stage' => (string) $stage->name,
            ]);
            if (Notifier::wantsEmail($user, Notifier::EVENT_POOL)) {
                Notifier::email(SendAlertEmail::POOL, $user, [
                    'file_id' => (int) $file->id,
                    'stage_id' => (int) $stage->id,
                    'client' => $client,
                    'label' => (string) $file->label,
                    'stage' => (string) $stage->name,
                    'conversation_url' => $conversation ? $conversation->url() : null,
                    'board_url' => Bridge::boardUrl(),
                ]);
            }
            $alerted[] = (int) $user->id;
        }
        return $alerted;
    }

    /** Active people who may take the file, the actor left out. */
    public static function recipients($file, $stage, $actor = null)
    {
        $listed = Bridge::stageUserIds($stage->id);
        $q = User::where('status', User::STATUS_ACTIVE);
        if ($listed) {
            $q->whereIn('id', $listed);
        }
        $actor_id = $actor ? (int) (is_object($actor) ? $actor->id : $actor) : 0;
        $out = [];
        foreach ($q->orderBy('id')->get() as $user) {
            if ($user->id == $actor_id) {
                continue;
            }
            if (!Bridge::canAccess($file, $user)) {
                continue;
            }
            $out[] = $user;
        }
        return $out;
    }

    /**
     * Take this hour's alert slot for the person and file. False when they
     * already had an alert for it in the last 60 minutes, or another request
     * took the slot first (the unique key).
     */
    public static function claim($file_id, $user_id)
    {
        $now = Clock::now();
        $recent = \DB::table('fa_pool_alerts')->where('file_id', (int) $file_id)->where('user_id', (int) $user_id)
            ->where('created_at', '>', $now->copy()->subHour()->format('Y-m-d H:i:s'))->exists();
        if ($recent) {
            return false;
        }
        try {
            \DB::table('fa_pool_alerts')->insert([
                'file_id' => (int) $file_id,
                'user_id' => (int) $user_id,
                'slot' => $now->copy()->setTimezone('UTC')->format('YmdH'),
                'created_at' => $now->format('Y-m-d H:i:s'),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            return false;
        }
        return true;
    }

    /** Rows older than two days are no longer needed for the hourly limit. */
    public static function prune()
    {
        if (Bridge::has('fa_pool_alerts')) {
            \DB::table('fa_pool_alerts')->where('created_at', '<', Clock::now()->subDays(2)->format('Y-m-d H:i:s'))->delete();
        }
    }

    public static function newestConversation($file)
    {
        $ids = Bridge::newestConversationIds([(int) $file->id]);
        return isset($ids[$file->id]) ? \App\Conversation::find($ids[$file->id]) : null;
    }

    public static function clientName($file)
    {
        $names = Bridge::customerNames([(int) $file->customer_id]);
        return $names[(int) $file->customer_id] ?? (string) $file->label;
    }

    /** Still worth an email when the job runs: open, same stage, unassigned, a pool, and they may take it. */
    public static function stillWaiting($file_id, $stage_id, $user)
    {
        if (!Settings::poolEnabled() || !Bridge::ready()) {
            return false;
        }
        $file = Bridge::file($file_id);
        if (!$file || $file->closed_at || $file->owner_user_id || (int) $file->stage_id !== (int) $stage_id) {
            return false;
        }
        $stage = Bridge::stage($stage_id);
        return $stage && !$stage->is_final && Bridge::mode($stage) === self::POOL && Bridge::canAccess($file, $user);
    }
}

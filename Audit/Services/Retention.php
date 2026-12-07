<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Services;

use App\Conversation;
use Illuminate\Support\Facades\Schema;
use Modules\Audit\Entities\AccessLog;
use Modules\Audit\Entities\Purge;

/**
 * Which closed conversations are past the firm's retention period, and the
 * guarded purge of them.
 *
 * A conversation is eligible when its status is Closed, it was closed
 * strictly more than N years before now, and none of its threads (customer
 * messages, replies, notes, line items, any type) is dated at or after that
 * cutoff. When the ClientFiles module's tables exist and the conversation
 * belongs to a client file, that file must also be closed strictly more than
 * N years ago.
 */
class Retention
{
    /** @var bool|null Override for tests; null means look at the schema. */
    private static $clientFiles = null;

    /** @var callable|null Test seam: called with (batch number, ids) before each batch is re-checked. */
    private static $batchHook = null;

    public static function setBatchHook(?callable $fn)
    {
        self::$batchHook = $fn;
    }

    public static function useClientFiles($flag)
    {
        self::$clientFiles = $flag;
    }

    public static function hasClientFiles()
    {
        if (self::$clientFiles !== null) {
            return self::$clientFiles;
        }
        return Schema::hasTable('cf_files') && Schema::hasTable('cf_file_conversations');
    }

    /** Conversations closed before this instant are past retention. Null when off. */
    public static function cutoff($years = null)
    {
        $years = $years ?? Settings::retentionYears();
        if (!$years) {
            return null;
        }
        // No overflow: from 29 Feb the cutoff lands on 28 Feb, never 1 Mar,
        // so a leap day never makes anything eligible early.
        return Clock::now()->subYearsNoOverflow($years);
    }

    /** Base query over eligible conversations, or null when retention is off. */
    public static function eligibleQuery($cutoff = null)
    {
        $cutoff = $cutoff ?: self::cutoff();
        if (!$cutoff) {
            return null;
        }
        $at = $cutoff->format('Y-m-d H:i:s');

        $q = \DB::table('conversations as c')
            ->where('c.status', Conversation::STATUS_CLOSED)
            ->whereNotNull('c.closed_at')
            ->where('c.closed_at', '<', $at)
            // closed_at alone is not trusted: some paths close a conversation
            // without setting it, and core never clears it on reopen. Any
            // thread at or after the cutoff (or with no date) keeps the
            // conversation. Uses the threads (conversation_id, created_at) index.
            ->whereNotExists(function ($t) use ($at) {
                $t->select(\DB::raw(1))
                    ->from('threads as t')
                    ->whereColumn('t.conversation_id', 'c.id')
                    ->where(function ($w) use ($at) {
                        $w->where('t.created_at', '>=', $at)->orWhereNull('t.created_at');
                    });
            });

        if (self::hasClientFiles()) {
            $q->leftJoin('cf_file_conversations as fc', 'fc.conversation_id', '=', 'c.id')
                ->leftJoin('cf_files as f', 'f.id', '=', 'fc.file_id')
                ->where(function ($w) use ($at) {
                    $w->whereNull('fc.conversation_id')
                        ->orWhere(function ($w2) use ($at) {
                            $w2->whereNotNull('f.closed_at')->where('f.closed_at', '<', $at);
                        });
                });
        }
        return $q;
    }

    /** Eligible counts per mailbox: [['mailbox_id', 'mailbox', 'count'], ...]. */
    public static function byMailbox()
    {
        $q = self::eligibleQuery();
        if (!$q) {
            return [];
        }
        return $q->leftJoin('mailboxes as m', 'm.id', '=', 'c.mailbox_id')
            ->groupBy('c.mailbox_id', 'm.name')
            ->orderBy('m.name')
            ->select('c.mailbox_id', 'm.name as mailbox', \DB::raw('COUNT(*) as cnt'))
            ->get()
            ->map(function ($r) {
                return ['mailbox_id' => (int) $r->mailbox_id, 'mailbox' => (string) $r->mailbox, 'count' => (int) $r->cnt];
            })->all();
    }

    public static function count()
    {
        $q = self::eligibleQuery();
        return $q ? (int) $q->count() : 0;
    }

    /** Ids in purge order (oldest closed first), at most $limit. */
    public static function eligibleIds($limit)
    {
        $q = self::eligibleQuery();
        if (!$q) {
            return [];
        }
        return $q->orderBy('c.closed_at')->orderBy('c.id')->limit((int) $limit)
            ->pluck('c.id')->map(function ($id) {
                return (int) $id;
            })->all();
    }

    /** Rows for the CSV of what is eligible. */
    public static function csvRows()
    {
        $q = self::eligibleQuery();
        if (!$q) {
            return [];
        }
        $q->leftJoin('mailboxes as m', 'm.id', '=', 'c.mailbox_id')
            ->leftJoin('customers as cu', 'cu.id', '=', 'c.customer_id')
            ->orderBy('c.closed_at')->orderBy('c.id')
            ->limit((int) config('audit.csv_max_rows', 100000));
        // The number users see: the id unless the install uses custom numbers.
        $numberCol = 'c.' . (Conversation::numberFieldName() === 'number' ? 'number' : 'id');
        $cols = ['c.id', $numberCol . ' as display_number', 'c.subject', 'c.customer_email', 'c.closed_at', 'm.name as mailbox', 'cu.first_name', 'cu.last_name'];
        if (self::hasClientFiles()) {
            $cols[] = 'f.closed_at as file_closed_at';
        }
        return $q->select($cols)->get()->map(function ($r) {
            return [
                (string) $r->mailbox,
                (int) $r->display_number,
                (string) $r->subject,
                trim($r->first_name . ' ' . $r->last_name),
                (string) $r->customer_email,
                (string) $r->closed_at,
                isset($r->file_closed_at) ? (string) $r->file_closed_at : '',
            ];
        })->all();
    }

    public static function csvHeader()
    {
        return ['Mailbox', 'Conversation number', 'Subject', 'Customer', 'Customer email', 'Closed (server time)', 'Client file closed (server time)'];
    }

    /** Closed client files past retention, newest first, at most $limit. Empty without ClientFiles. */
    public static function closedFiles($limit = 200)
    {
        $cutoff = self::cutoff();
        if (!$cutoff || !self::hasClientFiles()) {
            return [];
        }
        return \DB::table('cf_files as f')
            ->leftJoin('customers as cu', 'cu.id', '=', 'f.customer_id')
            ->whereNotNull('f.closed_at')
            ->where('f.closed_at', '<', $cutoff->format('Y-m-d H:i:s'))
            ->orderBy('f.closed_at', 'desc')
            ->limit($limit)
            ->select('f.id', 'f.label', 'f.closed_at', 'cu.first_name', 'cu.last_name',
                // Count only links whose conversation still exists.
                \DB::raw('(SELECT COUNT(*) FROM ' . \DB::getTablePrefix() . 'cf_file_conversations fc JOIN ' . \DB::getTablePrefix() . 'conversations cc ON cc.id = fc.conversation_id WHERE fc.file_id = f.id) as conversations'))
            ->get()->all();
    }

    public static function closedFilesCount()
    {
        $cutoff = self::cutoff();
        if (!$cutoff || !self::hasClientFiles()) {
            return 0;
        }
        return (int) \DB::table('cf_files')->whereNotNull('closed_at')
            ->where('closed_at', '<', $cutoff->format('Y-m-d H:i:s'))->count();
    }

    /** What one purge run would delete right now: ids, count, fingerprint. */
    public static function plan()
    {
        $ids = self::eligibleIds(self::cap());
        return ['ids' => $ids, 'count' => count($ids), 'fingerprint' => self::fingerprint($ids)];
    }

    public static function fingerprint(array $ids)
    {
        return hash('sha256', implode(',', $ids));
    }

    public static function cap()
    {
        return max(1, (int) config('audit.purge_cap', 500));
    }

    public static function phraseFor($count)
    {
        return 'PURGE ' . (int) $count;
    }

    /**
     * Run a purge if every check passes. Throws PurgeRefused, with a message
     * for the admin, before deleting anything when one fails.
     *
     * Each batch is checked again just before it is deleted; conversations
     * that stopped being eligible since the plan (a client replied, a file
     * was reopened) are skipped and listed in the record. With
     * $removeAccessLog, this module's own view rows for the deleted
     * conversations are removed too.
     *
     * @return Purge the record of the run
     */
    public static function purge($user, $phrase, $expectedCount, $expectedFingerprint, $ip = null, $removeAccessLog = false)
    {
        $years = Settings::retentionYears();
        $cutoff = self::cutoff($years);
        if (!$years || !$cutoff) {
            throw new PurgeRefused('No retention period is set, so nothing is eligible.');
        }
        if (!is_string($phrase) || !is_string($expectedFingerprint) || !(is_string($expectedCount) || is_int($expectedCount)) || !is_numeric($expectedCount) || (string) (int) $expectedCount !== (string) $expectedCount) {
            throw new PurgeRefused('The confirmation was incomplete. Nothing was deleted.');
        }
        $expectedCount = (int) $expectedCount;
        if ($expectedCount < 1) {
            throw new PurgeRefused('There is nothing to purge.');
        }
        if ($phrase !== self::phraseFor($expectedCount)) {
            throw new PurgeRefused('The confirmation phrase did not match. Nothing was deleted.');
        }

        $plan = self::plan();
        if ($plan['count'] !== $expectedCount || !hash_equals($plan['fingerprint'], $expectedFingerprint)) {
            throw new PurgeRefused('The eligible conversations changed since the count was shown (now ' . $plan['count'] . '). Nothing was deleted. Review the report again.');
        }

        // A web request must not stop half way because the admin closed the
        // tab or PHP's time limit ran out. Never lower an unlimited limit.
        ignore_user_abort(true);
        $limit = max(60, (int) config('audit.purge_time_limit', 900));
        $current = (int) ini_get('max_execution_time');
        if ($current !== 0 && $current < $limit && function_exists('set_time_limit')) {
            @set_time_limit($limit);
        }

        // The record is written before anything is deleted, so a run that
        // dies half way still leaves one.
        $now = Clock::now();
        $record = Purge::start([
            'user_id' => $user ? $user->id : null,
            'user_name' => $user ? mb_substr(trim($user->getFullName()) ?: (string) $user->email, 0, 191) : '',
            'years' => $years,
            'cutoff_at' => $cutoff,
            'requested_count' => $expectedCount,
            'purged_count' => 0,
            'skipped_count' => 0,
            'fingerprint' => $plan['fingerprint'],
            'ip' => is_string($ip) ? mb_substr($ip, 0, 45) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $recordId = (int) $record->id;
        register_shutdown_function(function () use ($recordId) {
            Retention::closeIfStillRunning($recordId);
        });

        $done = 0;
        $skipped = [];
        $logRemoved = $removeAccessLog ? 0 : null;
        $error = null;
        try {
            $n = 0;
            foreach (array_chunk($plan['ids'], max(1, (int) config('audit.purge_batch', 100))) as $batch) {
                $n++;
                if (self::$batchHook) {
                    call_user_func(self::$batchHook, $n, $batch);
                }
                $deleted = self::deleteBatch($batch, $cutoff);
                $done += count($deleted);
                $skipped = array_merge($skipped, array_values(array_diff($batch, $deleted)));
                if ($removeAccessLog && $deleted) {
                    $logRemoved += AccessLog::where('action', AccessLog::ACTION_VIEW)->whereIn('conversation_id', $deleted)->delete();
                }
                Purge::progress($recordId, self::progressValues($done, $skipped, $logRemoved));
            }
        } catch (\Throwable $e) {
            $error = $e;
        } finally {
            $final = self::progressValues($done, $skipped, $logRemoved);
            $final['outcome'] = $error ? Purge::OUTCOME_FAILED : Purge::OUTCOME_DONE;
            $final['finished_at'] = Clock::now();
            if ($error) {
                $final['error'] = mb_substr(get_class($error) . ': ' . $error->getMessage(), 0, 191);
            }
            Purge::progress($recordId, $final);
        }

        if ($error) {
            \Helper::logException($error, '[Audit] purge stopped after ' . $done . ' conversations');
        }
        return Purge::find($recordId);
    }

    /**
     * Delete the ids of one batch that are still eligible right now, inside
     * a transaction that holds row locks on those conversations. Returns the
     * ids that were deleted; the rest were no longer eligible.
     */
    private static function deleteBatch(array $batch, $cutoff)
    {
        return \DB::transaction(function () use ($batch, $cutoff) {
            // Lock the rows first so a reply cannot change them between the
            // check and the delete. The check below then reads current data.
            \DB::table('conversations')->whereIn('id', $batch)->lockForUpdate()->pluck('id');
            $still = self::eligibleQuery($cutoff)->whereIn('c.id', $batch)->pluck('c.id')->map(function ($id) {
                return (int) $id;
            })->unique()->all();
            // Keep the plan's order.
            $still = array_values(array_intersect($batch, $still));
            if ($still) {
                // Core's own delete-forever: fires conversations.before_delete_forever
                // for other modules, removes attachments from disk and the
                // database, threads, followers and folder links, then fixes counters.
                Conversation::deleteConversationsForever($still);
            }
            return $still;
        });
    }

    private static function progressValues($done, array $skipped, $logRemoved)
    {
        $v = [
            'purged_count' => $done,
            'skipped_count' => count($skipped),
            'skipped_ids' => $skipped ? implode(',', $skipped) : null,
        ];
        if ($logRemoved !== null) {
            $v['log_rows_removed'] = $logRemoved;
        }
        return $v;
    }

    /**
     * Shutdown handler: if PHP stops (fatal error, time limit) while a purge
     * record is still "running", mark it failed. If even this cannot run, the
     * row stays "running" and the page shows it as interrupted.
     */
    public static function closeIfStillRunning($id)
    {
        try {
            Purge::progress($id, [
                'outcome' => Purge::OUTCOME_FAILED,
                'finished_at' => Clock::now(),
                'error' => 'PHP stopped before finishing (fatal error or time limit).',
            ]);
        } catch (\Throwable $e) {
            // Nothing more can be done at shutdown.
        }
    }

    /** "Skipped N: no longer eligible." for a record that skipped any, else ''. */
    public static function skippedText($purge)
    {
        $n = (int) ($purge->skipped_count ?? 0);
        return $n > 0 ? 'Skipped ' . $n . ': no longer eligible.' : '';
    }
}

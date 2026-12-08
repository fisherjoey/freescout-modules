<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Services;

use App\User;
use Carbon\Carbon;
use Modules\FileAlerts\Jobs\SendAlertEmail;

/**
 * Feature B: the daily list of each person's late, due soon and stuck files,
 * and the weekly summary of all files for admins.
 *
 * A file is flagged when it is open and not in a final stage, and:
 * - late: its due date is before today (instance time zone);
 * - due soon: its due date is today or within the next 7 days;
 * - stuck: it has been in its current stage, or waiting on the client, for
 *   more whole days than the stage's limit (the default, or the stage's own
 *   limit; 0 turns it off for that stage).
 * Each file is listed once and counted under its most urgent reason, in that
 * order: late, due soon, stuck.
 */
class Digest
{
    const DAILY = 'daily';
    const WEEKLY = 'weekly';

    public static function maxRows()
    {
        return max(1, (int) config('filealerts.max_rows', 25));
    }

    public static function worstRows()
    {
        return max(1, (int) config('filealerts.worst_rows', 15));
    }

    public static function dueSoonDays()
    {
        return max(0, (int) config('filealerts.due_soon_days', 7));
    }

    /**
     * Work out the flags of one file row from Bridge::openFiles(). Adds
     * late_days, due_in, stage_days, threshold, stuck, waiting_days, waiting,
     * primary (late, due_soon, stuck or null) and a sort key.
     */
    public static function assess(array $row, Carbon $now, array $overrides, $default)
    {
        $tz = config('app.timezone');
        $local = $now->copy()->setTimezone($tz);
        $today = $local->copy()->startOfDay();
        $row['late_days'] = null;
        $row['due_in'] = null;
        if (!empty($row['due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $row['due_date'])) {
            $due = Carbon::createFromFormat('Y-m-d H:i:s', $row['due_date'] . ' 00:00:00', $tz);
            $diff = (int) $today->diffInDays($due, false);
            if ($diff < 0) {
                $row['late_days'] = -$diff;
            } elseif ($diff <= self::dueSoonDays()) {
                $row['due_in'] = $diff;
            }
        }

        $row['threshold'] = Settings::thresholdFor($row['stage_id'], $overrides, $default);
        $row['stage_days'] = self::wholeDays($row['since'] ?? null, $local);
        $row['waiting_days'] = self::wholeDays($row['waiting_since'] ?? null, $local);
        $limit = (int) $row['threshold'];
        $row['stuck'] = $limit > 0 && $row['stage_days'] !== null && $row['stage_days'] > $limit;
        $row['waiting'] = $limit > 0 && $row['waiting_days'] !== null && $row['waiting_days'] > $limit;

        if ($row['late_days'] !== null) {
            $row['primary'] = 'late';
            $row['sort'] = [0, -$row['late_days'], $row['id']];
        } elseif ($row['due_in'] !== null) {
            $row['primary'] = 'due_soon';
            $row['sort'] = [1, $row['due_in'], $row['id']];
        } elseif ($row['stuck'] || $row['waiting']) {
            $over = max($row['stuck'] ? $row['stage_days'] - $limit : 0, $row['waiting'] ? $row['waiting_days'] - $limit : 0);
            $row['primary'] = 'stuck';
            $row['sort'] = [2, -$over, $row['id']];
        } else {
            $row['primary'] = null;
            $row['sort'] = [3, 0, $row['id']];
        }
        return $row;
    }

    private static function wholeDays($since, Carbon $now)
    {
        if (!$since) {
            return null;
        }
        $at = $since instanceof Carbon ? $since : Carbon::parse((string) $since, config('app.timezone'));
        $secs = $now->getTimestamp() - $at->getTimestamp();
        return $secs > 0 ? intdiv($secs, 86400) : 0;
    }

    /** Every open file, assessed and sorted most urgent first. */
    public static function assessAll(?Carbon $now = null)
    {
        $now = $now ?: Clock::now();
        $overrides = Settings::overrides();
        $default = Settings::defaultDays();
        $rows = [];
        foreach (Bridge::openFiles() as $row) {
            $rows[] = self::assess($row, $now, $overrides, $default);
        }
        usort($rows, function ($a, $b) {
            return $a['sort'] <=> $b['sort'];
        });
        return self::decorate($rows);
    }

    /** Names, conversation links and the due date as shown. */
    private static function decorate(array $rows)
    {
        $customers = Bridge::customerNames(array_column($rows, 'customer_id'));
        $convs = Bridge::newestConversationIds(array_column($rows, 'id'));
        $owner_ids = array_values(array_unique(array_filter(array_column($rows, 'owner_user_id'))));
        $owners = $owner_ids ? User::whereIn('id', $owner_ids)->get()->mapWithKeys(function ($u) {
            return [$u->id => $u->getFullName()];
        })->all() : [];
        foreach ($rows as &$r) {
            $r['client'] = $customers[$r['customer_id']] ?? $r['label'];
            $r['owner'] = $r['owner_user_id'] ? ($owners[$r['owner_user_id']] ?? '') : '';
            $r['conversation_id'] = $convs[$r['id']] ?? null;
            $r['url'] = $r['conversation_id'] ? \App\Conversation::conversationUrl($r['conversation_id']) : Bridge::boardUrl();
            $r['due'] = $r['due_date'] ? Carbon::createFromFormat('Y-m-d', $r['due_date'])->format('M j, Y') : '';
        }
        unset($r);
        return $rows;
    }

    /** The person's own flagged files that they can open, most urgent first. */
    public static function itemsFor($user, array $assessed)
    {
        $out = [];
        foreach ($assessed as $row) {
            if (!$row['primary'] || (int) $row['owner_user_id'] !== (int) $user->id) {
                continue;
            }
            if (!Bridge::canAccess(Bridge::file($row['id']), $user)) {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    public static function counts(array $items)
    {
        $c = ['late' => 0, 'due_soon' => 0, 'stuck' => 0];
        foreach ($items as $i) {
            if ($i['primary']) {
                $c[$i['primary']]++;
            }
        }
        return $c;
    }

    /** The plain-text reasons for one row, in the reader's language. */
    public static function reasons(array $i)
    {
        $out = [];
        if (isset($i['late_days']) && $i['late_days'] !== null) {
            $out[] = (int) $i['late_days'] === 1 ? __('Late by 1 day') : Text::t('Late by :n days', ['n' => (int) $i['late_days']]);
        }
        if (isset($i['due_in']) && $i['due_in'] !== null) {
            $d = (int) $i['due_in'];
            $out[] = $d === 0 ? __('Due today') : ($d === 1 ? __('Due tomorrow') : Text::t('Due in :n days', ['n' => $d]));
        }
        if (!empty($i['stuck'])) {
            $out[] = Text::t('In :stage for :n days (limit :limit)', ['stage' => $i['stage_name'], 'n' => (int) $i['stage_days'], 'limit' => (int) $i['threshold']]);
        }
        if (!empty($i['waiting'])) {
            $out[] = Text::t('Waiting on the client for :n days', ['n' => (int) $i['waiting_days']]);
        }
        return $out;
    }

    /** Only what the email needs, so the queued job stays small. */
    private static function slim(array $i)
    {
        $keep = ['id', 'client', 'label', 'stage_name', 'owner', 'due', 'url', 'primary', 'late_days', 'due_in',
                 'stuck', 'stage_days', 'threshold', 'waiting', 'waiting_days'];
        return array_intersect_key($i, array_flip($keep));
    }

    /**
     * Weekly numbers over all flagged files: per stage, per owner
     * ("Unassigned" last), totals, and the worst files.
     */
    public static function summary(array $assessed)
    {
        $stages = [];
        foreach (Bridge::openStageNames() as $id => $name) {
            $stages[$id] = ['name' => $name, 'open' => 0, 'late' => 0, 'due_soon' => 0, 'stuck' => 0];
        }
        $owners = [];
        $totals = ['open' => 0, 'late' => 0, 'due_soon' => 0, 'stuck' => 0, 'flagged' => 0];
        $worst = [];
        foreach ($assessed as $r) {
            $sid = $r['stage_id'];
            if (!isset($stages[$sid])) {
                $stages[$sid] = ['name' => $r['stage_name'], 'open' => 0, 'late' => 0, 'due_soon' => 0, 'stuck' => 0];
            }
            $oid = (int) ($r['owner_user_id'] ?: 0);
            if (!isset($owners[$oid])) {
                $owners[$oid] = ['name' => $oid ? ($r['owner'] !== '' ? $r['owner'] : Text::t('User #:id', ['id' => $oid])) : __('Unassigned'),
                                 'open' => 0, 'late' => 0, 'due_soon' => 0, 'stuck' => 0];
            }
            $stages[$sid]['open']++;
            $owners[$oid]['open']++;
            $totals['open']++;
            if ($r['primary']) {
                $stages[$sid][$r['primary']]++;
                $owners[$oid][$r['primary']]++;
                $totals[$r['primary']]++;
                $totals['flagged']++;
                if (count($worst) < self::worstRows()) {
                    $worst[] = self::slim($r);
                }
            }
        }
        $unassigned = $owners[0] ?? null;
        unset($owners[0]);
        uasort($owners, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });
        $owners = array_values($owners);
        if ($unassigned) {
            $owners[] = $unassigned;
        }
        return [
            'stages' => array_values(array_filter($stages, function ($s) {
                return $s['open'] > 0;
            })),
            'owners' => $owners,
            'totals' => $totals,
            'worst' => $worst,
        ];
    }

    /** Claim today's list of $kind for the person; false if it was already sent. */
    public static function claimDay($user_id, $kind, Carbon $now, $items)
    {
        try {
            \DB::table('fa_digests')->insert([
                'user_id' => (int) $user_id,
                'kind' => $kind,
                'day' => $now->copy()->setTimezone(config('app.timezone'))->format('Y-m-d'),
                'items' => (int) $items,
                'created_at' => $now->format('Y-m-d H:i:s'),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            return false;
        }
        return true;
    }

    public static function emptyStats()
    {
        return [
            // Sent: daily lists by email (held ones included), daily lists in
            // the bell only (split by why there was no email), weekly summaries.
            'daily_email' => 0, 'daily_bell_only' => 0, 'daily_bell_no_mailbox' => 0, 'daily_bell_no_address' => 0, 'weekly' => 0,
            'skipped' => ['nothing' => 0, 'duplicate' => 0, 'email_off' => 0, 'no_mailbox' => 0,
                          'weekly_nothing' => 0, 'weekly_duplicate' => 0, 'weekly_no_mailbox' => 0],
            // Emails that wait: for the end of the quiet hours, or for a later day (daily limit).
            'quiet' => 0, 'held' => 0,
            // Every email (daily or weekly) that no mailbox could send.
            'no_mailbox' => 0,
            'notes' => [],
        ];
    }

    /** One person's daily list. $test: the admin's own test, which always emails and is never claimed. */
    public static function sendDaily($user, array $assessed, Carbon $now, $test, array &$stats)
    {
        $items = self::itemsFor($user, $assessed);
        if (!$items && !$test) {
            $stats['skipped']['nothing']++;
            return;
        }
        if (!$test && !self::claimDay($user->id, self::DAILY, $now, count($items))) {
            $stats['skipped']['duplicate']++;
            return;
        }
        $counts = self::counts($items);
        $bell = false;
        foreach ($items as $i) {
            if ($i['conversation_id']) {
                $bell = Notifier::bell($user, \App\Conversation::find($i['conversation_id']), array_merge(['type' => 'digest'], $counts));
                break;
            }
        }
        $email = $test || Notifier::wantsEmail($user, Notifier::EVENT_DIGEST);
        $sent = $email ? Notifier::email(SendAlertEmail::DIGEST, $user, [
            'test' => (bool) $test,
            'counts' => $counts,
            'total' => count($items),
            'items' => array_map([self::class, 'slim'], array_slice($items, 0, self::maxRows())),
            'more' => max(0, count($items) - self::maxRows()),
            'board_url' => Bridge::boardUrl(true),
        ]) : null;
        self::countEmail($sent, $stats);
        if (self::emailed($sent)) {
            $stats['daily_email']++;
        } elseif (!$email) {
            // The person turned the daily email off.
            $bell ? $stats['daily_bell_only']++ : $stats['skipped']['email_off']++;
        } elseif ($sent === Notifier::NO_MAILBOX) {
            $bell ? $stats['daily_bell_no_mailbox']++ : $stats['skipped']['no_mailbox']++;
        } else {
            // No email address, or no day with room in the next year.
            $bell ? $stats['daily_bell_no_address']++ : $stats['skipped']['email_off']++;
        }
    }

    private static function emailed($outcome)
    {
        return in_array($outcome, [Notifier::QUEUED, Notifier::QUIET, Notifier::HELD], true);
    }

    /** Note emails held for the daily limit, and emails no mailbox could send. */
    private static function countEmail($outcome, array &$stats)
    {
        if ($outcome === Notifier::HELD) {
            $stats['held'] = ($stats['held'] ?? 0) + 1;
        } elseif ($outcome === Notifier::QUIET) {
            $stats['quiet'] = ($stats['quiet'] ?? 0) + 1;
        } elseif ($outcome === Notifier::NO_MAILBOX) {
            $stats['no_mailbox'] = ($stats['no_mailbox'] ?? 0) + 1;
        }
    }

    /** One admin's weekly summary of all files (email only). */
    public static function sendWeekly($admin, array $assessed, Carbon $now, $test, array &$stats)
    {
        $summary = self::summary($assessed);
        if (!$summary['totals']['flagged'] && !$test) {
            $stats['skipped']['weekly_nothing']++;
            return;
        }
        if (!Settings::sendingMailbox()) {
            // Email only, and nothing can send it: do not use up the week's summary.
            self::countEmail(Notifier::NO_MAILBOX, $stats);
            $stats['skipped']['weekly_no_mailbox']++;
            return;
        }
        if (!$test && !self::claimDay($admin->id, self::WEEKLY, $now, $summary['totals']['flagged'])) {
            $stats['skipped']['weekly_duplicate']++;
            return;
        }
        $sent = Notifier::email(SendAlertEmail::WEEKLY, $admin, array_merge($summary, [
            'test' => (bool) $test,
            'board_url' => Bridge::boardUrl(),
        ]));
        self::countEmail($sent, $stats);
        if (self::emailed($sent)) {
            $stats['weekly']++;
        }
    }

    /**
     * The scheduled run: every active person's daily list, and on Mondays
     * (or when $weekly is true) each admin's weekly summary.
     */
    public static function runScheduled($weekly = null)
    {
        $now = Clock::now();
        $run_id = self::startRun('scheduled', null, $now);
        $stats = self::emptyStats();
        if (!Bridge::ready()) {
            $stats['notes'][] = 'no_client_files';
            return self::finishRun($run_id, $stats);
        }
        PoolAlerts::prune();
        Notifier::pruneCounts();
        $assessed = self::assessAll($now);
        if (Settings::digestEnabled()) {
            foreach (User::where('status', User::STATUS_ACTIVE)->orderBy('id')->get() as $user) {
                self::sendDaily($user, $assessed, $now, false, $stats);
            }
        } else {
            $stats['notes'][] = 'daily_off';
        }
        $weekly = $weekly ?? ((int) $now->copy()->setTimezone(config('app.timezone'))->dayOfWeek === Carbon::MONDAY);
        if ($weekly) {
            if (Settings::weeklyEnabled()) {
                foreach (User::where('status', User::STATUS_ACTIVE)->where('role', User::ROLE_ADMIN)->orderBy('id')->get() as $admin) {
                    self::sendWeekly($admin, $assessed, $now, false, $stats);
                }
            } else {
                $stats['notes'][] = 'weekly_off';
            }
        }
        return self::finishRun($run_id, $stats);
    }

    /** "Send me a test digest now": the admin's own daily list and the weekly summary, to them only. */
    public static function runTest($admin)
    {
        $now = Clock::now();
        $run_id = self::startRun('test', $admin->id, $now);
        $stats = self::emptyStats();
        if (!Bridge::ready()) {
            $stats['notes'][] = 'no_client_files';
            return self::finishRun($run_id, $stats);
        }
        $assessed = self::assessAll($now);
        self::sendDaily($admin, $assessed, $now, true, $stats);
        if ($admin->isAdmin()) {
            self::sendWeekly($admin, $assessed, $now, true, $stats);
        }
        return self::finishRun($run_id, $stats);
    }

    private static function startRun($kind, $user_id, Carbon $now)
    {
        return \DB::table('fa_runs')->insertGetId([
            'kind' => $kind,
            'user_id' => $user_id,
            'started_at' => $now->format('Y-m-d H:i:s'),
        ]);
    }

    private static function finishRun($id, array $stats)
    {
        $sent = $stats['daily_email'] + $stats['daily_bell_only'] + $stats['daily_bell_no_mailbox']
            + $stats['daily_bell_no_address'] + $stats['weekly'];
        \DB::table('fa_runs')->where('id', $id)->update([
            'sent' => $sent,
            'skipped' => array_sum($stats['skipped']),
            'details' => json_encode($stats),
            'finished_at' => Clock::now()->format('Y-m-d H:i:s'),
        ]);
        $stats['run_id'] = $id;
        return $stats;
    }

    /** The newest run of a kind, with its details decoded, or null. */
    public static function lastRun($kind)
    {
        if (!Bridge::has('fa_runs')) {
            return null;
        }
        $row = \DB::table('fa_runs')->where('kind', $kind)->orderBy('id', 'desc')->first();
        if ($row) {
            $row->stats = json_decode((string) $row->details, true) ?: self::emptyStats();
        }
        return $row;
    }
    /** Plain sentences for the "last run" panel: ['sent' => [...], 'skipped' => [...], 'notes' => [...]]. */
    public static function describe(array $stats)
    {
        $n = function ($key, $count) {
            return Text::t($key, ['n' => (int) $count]);
        };
        $sent = [];
        $skipped = [];
        $notes = [];
        $sentLines = [
            'daily_email' => 'Daily lists sent by email and shown in the bell: :n',
            'daily_bell_only' => 'Daily lists shown in the bell only, because the person turned the email off: :n',
            'daily_bell_no_mailbox' => 'Daily lists shown in the bell only, because no mailbox has outgoing email set up: :n',
            'daily_bell_no_address' => 'Daily lists shown in the bell only, because the email could not be queued (no email address, or no day with room): :n',
            'weekly' => 'Weekly summaries sent to admins: :n',
            'quiet' => 'Emails waiting for the quiet hours to end: :n',
            'held' => 'Emails moved to a later day because the mailbox reached its daily limit: :n',
        ];
        foreach ($sentLines as $key => $text) {
            if (!empty($stats[$key])) {
                $sent[] = $n($text, $stats[$key]);
            }
        }
        $why = [
            'nothing' => 'People with nothing late, due soon or stuck: :n',
            'duplicate' => 'People who already had their list today: :n',
            'email_off' => 'People who turned the email off and had no conversation to show in the bell: :n',
            'no_mailbox' => 'People not emailed because no mailbox has outgoing email set up, with no conversation to show in the bell: :n',
            'weekly_nothing' => 'Admins not sent the weekly summary because nothing was late, due soon or stuck: :n',
            'weekly_duplicate' => 'Admins who already had this week\'s summary: :n',
            'weekly_no_mailbox' => 'Admins not sent the weekly summary because no mailbox has outgoing email set up: :n',
        ];
        foreach ($why as $key => $text) {
            if (!empty($stats['skipped'][$key])) {
                $skipped[] = $n($text, $stats['skipped'][$key]);
            }
        }
        $note_text = [
            'no_client_files' => __('Client files is not installed, so there was nothing to check.'),
            'daily_off' => __('Daily lists are turned off.'),
            'weekly_off' => __('The weekly summary is turned off.'),
        ];
        foreach ($stats['notes'] ?? [] as $note) {
            if (isset($note_text[$note])) {
                $notes[] = $note_text[$note];
            }
        }
        return ['sent' => $sent, 'skipped' => $skipped, 'notes' => $notes];
    }
}

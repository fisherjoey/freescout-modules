<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Services;

use Carbon\Carbon;

/**
 * The three client file reports that read the stage history and due dates:
 * Time in stages, Capacity by person and Due dates.
 *
 * Every query here uses the query builder with bound parameters, so the table
 * prefix is applied by Laravel. Durations and day counts are worked out in
 * PHP (Stats), never with SQL date functions. Each report first asks
 * ReportService which tables and columns it needs are missing and returns
 * null (Client Files not installed) or ['missing' => [...]] instead of
 * querying anything that is not there.
 */
class FileReports
{
    /** Tables and columns each report reads. */
    const NEEDS = [
        'stages' => [
            'cf_stages' => ['id', 'name', 'position', 'is_final'],
            'cf_files' => ['id'],
            'cf_stage_history' => ['file_id', 'stage_id', 'entered_at', 'left_at'],
        ],
        'capacity' => [
            'cf_stages' => ['id', 'name', 'position', 'is_final'],
            'cf_files' => ['id', 'stage_id', 'owner_user_id', 'closed_at', 'created_at', 'due_date'],
            // owner_user_id is optional: without it the per-person period columns are left empty.
            'cf_stage_history' => ['file_id', 'stage_id', 'entered_at', 'left_at'],
        ],
        'duedates' => [
            'cf_stages' => ['id', 'name', 'position', 'is_final'],
            'cf_files' => ['id', 'customer_id', 'label', 'stage_id', 'owner_user_id', 'closed_at', 'due_date'],
            'cf_file_conversations' => ['file_id', 'conversation_id'],
        ],
    ];

    /** Rows in the "most urgent" list of the Due dates report. */
    const URGENT_LIMIT = 25;

    /** @var ReportService */
    protected $svc;

    public function __construct(ReportService $svc)
    {
        $this->svc = $svc;
    }

    /** A database timestamp (app timezone) as unix seconds. */
    protected function ts($value)
    {
        return Carbon::parse($value, config('app.timezone'))->getTimestamp();
    }

    /** Stages in board order. */
    protected function stages()
    {
        $out = [];
        foreach (\DB::table('cf_stages as s')->orderBy('s.position')->orderBy('s.id')->get(['s.id', 's.name', 's.is_final']) as $s) {
            $out[(int) $s->id] = ['id' => (int) $s->id, 'name' => (string) $s->name, 'final' => (bool) $s->is_final];
        }
        return $out;
    }

    protected function finalIds(array $stages)
    {
        return array_values(array_keys(array_filter($stages, function ($s) {
            return $s['final'];
        })));
    }

    /** Today's date in the viewer's timezone. */
    protected function today(Filters $f)
    {
        return $this->svc->now()->setTimezone($f->tz)->format('Y-m-d');
    }

    /**
     * Visits of every file that entered a final stage in the period, with
     * all their earlier visits (needed for the start of the file).
     */
    protected function completionVisits(Filters $f, array $finalIds, $withOwner)
    {
        if (!$finalIds) {
            return [];
        }
        $cols = ['h.file_id', 'h.stage_id', 'h.entered_at', 'h.left_at'];
        if ($withOwner) {
            $cols[] = 'h.owner_user_id';
        }
        $rows = \DB::table('cf_stage_history as h')
            ->whereIn('h.file_id', function ($q) use ($f, $finalIds) {
                $q->from('cf_stage_history as h2')->select('h2.file_id')
                    ->whereIn('h2.stage_id', $finalIds)
                    ->whereBetween('h2.entered_at', [$f->fromDb(), $f->toDb()]);
            })
            ->orderBy('h.file_id')->orderBy('h.entered_at')
            ->get($cols);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'file_id' => (int) $r->file_id,
                'stage_id' => (int) $r->stage_id,
                'entered' => $this->ts($r->entered_at),
                'left' => $r->left_at === null ? null : $this->ts($r->left_at),
                'owner' => $withOwner && $r->owner_user_id !== null ? (int) $r->owner_user_id : null,
            ];
        }
        return $out;
    }

    /**
     * Time in stages (admin only). For stage visits that started in the
     * period: per stage, the median and 90th percentile of finished visits,
     * and the visits still open with their average age. Final stages are left
     * out (a file stays there once it is done). Also the files completed in
     * the period and the median days from their first stage to completion.
     */
    public function timeInStages(Filters $f)
    {
        $missing = $this->svc->fileReportMissing('stages');
        if ($missing === null) {
            return null;
        }
        if ($missing) {
            return ['missing' => $missing];
        }
        $stages = $this->stages();
        $finalIds = $this->finalIds($stages);

        $visits = [];
        foreach (\DB::table('cf_stage_history as h')
            ->whereBetween('h.entered_at', [$f->fromDb(), $f->toDb()])
            ->get(['h.stage_id', 'h.entered_at', 'h.left_at']) as $r) {
            $visits[] = [
                'stage_id' => (int) $r->stage_id,
                'entered' => $this->ts($r->entered_at),
                'left' => $r->left_at === null ? null : $this->ts($r->left_at),
            ];
        }
        $nowTs = $this->svc->now()->getTimestamp();
        $times = Stats::stageTimes($visits, $nowTs);

        $rows = [];
        foreach ($stages as $id => $s) {
            if ($s['final']) {
                continue;
            }
            $t = $times[$id] ?? ['visits' => 0, 'median_days' => null, 'p90_days' => null, 'open' => 0, 'open_avg_days' => null];
            $rows[] = ['stage_id' => $id, 'stage' => $s['name']] + $t;
        }

        $done = Stats::completions(
            $this->completionVisits($f, $finalIds, false),
            $finalIds,
            $f->from->getTimestamp(),
            $f->to->getTimestamp()
        );
        $secs = array_column($done, 'seconds');

        return [
            'stages' => $rows,
            'slowest' => Stats::slowest($rows),
            'completed' => [
                'files' => count($done),
                'median_days' => Stats::days(Stats::median($secs)),
            ],
            'visits' => count($visits),
            'finished' => array_sum(array_column($rows, 'visits')),
            'open' => array_sum(array_column($rows, 'open')),
            'open_avg_days' => $this->openAverage($visits, $stages, $nowTs),
            'history_empty' => !\DB::table('cf_stage_history')->exists(),
            'has_final' => (bool) $finalIds,
        ];
    }

    /** Average age so far of the open visits to non-final stages, in days. */
    protected function openAverage(array $visits, array $stages, $nowTs)
    {
        $ages = [];
        foreach ($visits as $v) {
            if ($v['left'] === null && isset($stages[$v['stage_id']]) && !$stages[$v['stage_id']]['final']) {
                $ages[] = max(0, $nowTs - $v['entered']);
            }
        }
        return Stats::days(Stats::mean($ages));
    }

    /**
     * Capacity by person (admin only).
     *
     * Right now, per owner of open files (closed_at empty, not in a final
     * stage): open files, late, due within 7 days, average days in the
     * current stage. In the period: files completed (credited to whoever
     * owned the file when it left its last stage before completion), stage
     * visits finished (credited to history owner_user_id) and their median
     * days. Unassigned is its own row. Plus files entering one stage per week.
     */
    public function capacity(Filters $f)
    {
        $missing = $this->svc->fileReportMissing('capacity');
        if ($missing === null) {
            return null;
        }
        if ($missing) {
            return ['missing' => $missing];
        }
        $stages = $this->stages();
        $finalIds = $this->finalIds($stages);
        $today = $this->today($f);
        $hasChanged = in_array('stage_changed_at', $this->svc->clientFilesColumns()['cf_files'], true);
        $hasOwner = in_array('owner_user_id', $this->svc->tableColumns('cf_stage_history'), true);
        $since = $hasChanged
            ? 'COALESCE(' . $this->svc->colRef('f.stage_changed_at') . ', ' . $this->svc->colRef('f.created_at') . ')'
            : $this->svc->colRef('f.created_at');

        $blank = ['open' => 0, 'late' => 0, 'due_soon' => 0, 'ages' => [], 'completed' => 0, 'stage_secs' => []];
        $per = [];
        $key = function ($uid) {
            return $uid === null ? 'none' : (int) $uid;
        };

        $open = \DB::table('cf_files as f')->whereNull('f.closed_at')
            ->select('f.id', 'f.owner_user_id', 'f.due_date')->selectRaw($since . ' as since');
        if ($finalIds) {
            $open->whereNotIn('f.stage_id', $finalIds);
        }
        $nowTs = $this->svc->now()->getTimestamp();
        foreach ($open->get() as $r) {
            $k = $key($r->owner_user_id);
            $per[$k] = $per[$k] ?? $blank;
            $per[$k]['open']++;
            $b = Stats::dueBucket($r->due_date, $today);
            if ($b === 'late') {
                $per[$k]['late']++;
            } elseif ($b === 'week') {
                $per[$k]['due_soon']++;
            }
            $per[$k]['ages'][] = $r->since === null ? 0 : max(0, $nowTs - $this->ts($r->since));
        }

        if ($hasOwner) {
            $left = \DB::table('cf_stage_history as h')
                ->whereNotNull('h.left_at')
                ->whereBetween('h.left_at', [$f->fromDb(), $f->toDb()]);
            if ($finalIds) {
                $left->whereNotIn('h.stage_id', $finalIds);
            }
            foreach ($left->get(['h.owner_user_id', 'h.entered_at', 'h.left_at']) as $r) {
                $k = $key($r->owner_user_id);
                $per[$k] = $per[$k] ?? $blank;
                $per[$k]['stage_secs'][] = max(0, $this->ts($r->left_at) - $this->ts($r->entered_at));
            }
        }

        $done = Stats::completions($this->completionVisits($f, $finalIds, $hasOwner), $finalIds, $f->from->getTimestamp(), $f->to->getTimestamp());
        if ($hasOwner) {
            foreach ($done as $c) {
                $k = $key($c['by']);
                $per[$k] = $per[$k] ?? $blank;
                $per[$k]['completed']++;
            }
        }

        $ids = array_values(array_filter(array_keys($per), 'is_int'));
        $users = \App\User::where(function ($q) use ($ids) {
            $q->where('status', '!=', \App\User::STATUS_DELETED);
            if ($ids) {
                $q->orWhereIn('id', $ids);
            }
        })->get();

        $row = function ($uid, $name, $email, $p) use ($hasOwner) {
            if (!$hasOwner) {
                $p['completed'] = null;
            }
            return [
                'user_id' => $uid,
                'name' => $name,
                'email' => $email,
                'open' => $p['open'],
                'late' => $p['late'],
                'due_soon' => $p['due_soon'],
                'avg_stage_days' => Stats::days(Stats::mean($p['ages'])),
                'completed' => $p['completed'],
                'stages_done' => $hasOwner ? count($p['stage_secs']) : null,
                'median_stage_days' => Stats::days(Stats::median($p['stage_secs'])),
            ];
        };
        $rows = [];
        foreach ($users as $u) {
            $rows[] = $row((int) $u->id, $u->getFullName(), (string) $u->email, $per[(int) $u->id] ?? $blank);
        }
        usort($rows, function ($a, $b) {
            return [mb_strtolower($a['name']), $a['user_id']] <=> [mb_strtolower($b['name']), $b['user_id']];
        });
        // An owner id with no user row left (removed from the database) still gets its own row.
        foreach ($ids as $id) {
            if (!$users->contains('id', $id)) {
                $rows[] = $row($id, __('User #:id', ['id' => $id]), '', $per[$id]);
            }
        }
        $unassigned = $row(null, __('Unassigned'), '', $per['none'] ?? $blank);

        $all = array_merge($rows, [$unassigned]);
        return [
            'rows' => $rows,
            'unassigned' => $unassigned,
            'totals' => [
                'open' => array_sum(array_column($all, 'open')),
                'late' => array_sum(array_column($all, 'late')),
                'due_soon' => array_sum(array_column($all, 'due_soon')),
                'completed' => count($done),
            ],
            'peak' => $this->peakWeeks($f, $stages),
            'stages' => array_values(array_filter($stages, function ($s) {
                return !$s['final'];
            })),
            'history_empty' => !\DB::table('cf_stage_history')->exists(),
            'has_stage_changed' => $hasChanged,
            'has_history_owner' => $hasOwner,
        ];
    }

    /**
     * The stage the "Peak weeks" chart counts: the one picked in the URL if it
     * exists, else a stage called "Prep", else the first stage that is not
     * final, else the first stage.
     */
    public static function peakStage(array $stages, $wanted)
    {
        if ($wanted !== null && isset($stages[$wanted])) {
            return $stages[$wanted];
        }
        foreach ($stages as $s) {
            if (mb_strtolower(trim($s['name'])) === 'prep') {
                return $s;
            }
        }
        foreach ($stages as $s) {
            if (!$s['final']) {
                return $s;
            }
        }
        return $stages ? reset($stages) : null;
    }

    /**
     * Files entering one stage, per week of the period. Weeks start on
     * Monday in the viewer's timezone; the first and last weeks may be cut
     * by the period. A file that enters the stage twice in one week counts
     * once in that week.
     */
    protected function peakWeeks(Filters $f, array $stages)
    {
        $stage = self::peakStage($stages, $f->stageId);
        $weeks = [];
        $d = $f->from->copy()->startOfDay();
        $d->subDays((int) $d->format('N') - 1);
        while ($d->lte($f->to)) {
            $weeks[$d->format('Y-m-d')] = ['start' => $d->format('Y-m-d'), 'label' => $d->format('M j'), 'long' => $d->format('F j, Y'), 'files' => []];
            $d->addDays(7);
        }
        if ($stage) {
            $rows = \DB::table('cf_stage_history as h')
                ->where('h.stage_id', $stage['id'])
                ->whereBetween('h.entered_at', [$f->fromDb(), $f->toDb()])
                ->get(['h.file_id', 'h.entered_at']);
            foreach ($rows as $r) {
                $day = Carbon::parse($r->entered_at, config('app.timezone'))->setTimezone($f->tz)->startOfDay();
                $day->subDays((int) $day->format('N') - 1);
                $wk = $day->format('Y-m-d');
                if (isset($weeks[$wk])) {
                    $weeks[$wk]['files'][(int) $r->file_id] = true;
                }
            }
        }
        $out = [];
        foreach ($weeks as $w) {
            $w['files'] = count($w['files']);
            $out[] = $w;
        }
        $peak = null;
        foreach ($out as $w) {
            if ($w['files'] > 0 && ($peak === null || $w['files'] > $peak['files'])) {
                $peak = $w;
            }
        }
        return [
            'stage' => $stage,
            'weeks' => $out,
            'total' => array_sum(array_column($out, 'files')),
            'peak' => $peak,
            'peak_weeks' => $peak ? count(array_filter($out, function ($w) use ($peak) {
                return $w['files'] === $peak['files'];
            })) : 0,
        ];
    }

    /**
     * Limit a cf_files query to the files $user may open, by Client Files'
     * own rule. Normally this calls FileService::scopeAccessible itself, so a
     * change to that rule applies here too. FileService writes "c.mailbox_id"
     * by hand, which breaks when FreeScout runs with a table prefix; only then
     * the same rule is built here with every column passed through the
     * grammar. A test checks that both give the same files.
     */
    public function scopeAccessible($q, $user, $twin = false)
    {
        if ($user->isAdmin()) {
            return $q;
        }
        if (!$twin) {
            return \Modules\ClientFiles\Services\FileService::scopeAccessible($q, $user, 'cf_files.id');
        }
        $mailboxes = array_values(array_map('intval', (array) $user->mailboxesIdsCanView()));
        if (!$mailboxes) {
            return $q->whereRaw('0 = 1');
        }
        $sql = $this->svc->colRef('c.mailbox_id') . ' in (' . implode(',', array_fill(0, count($mailboxes), '?')) . ')';
        $bindings = $mailboxes;
        if ($user->canSeeOnlyAssignedConversations()) {
            $sql .= ' and (' . $this->svc->colRef('c.user_id') . ' = ? or ' . $this->svc->colRef('c.created_by_user_id') . ' = ?)';
            $bindings[] = (int) $user->id;
            $bindings[] = (int) $user->id;
        }
        return $q->whereIn('cf_files.id', function ($sub) use ($sql, $bindings) {
            $sub->from('cf_file_conversations as fc')->join('conversations as c', 'c.id', '=', 'fc.conversation_id')
                ->select('fc.file_id')->groupBy('fc.file_id')
                ->havingRaw('sum(case when (' . $sql . ') then 0 else 1 end) = 0', $bindings);
        });
    }

    /**
     * Due dates (any signed-in user). Open files (closed_at empty, not in a
     * final stage) grouped by due date and stage, and the most urgent files.
     *
     * Non-admins see only the files Client Files lets them open
     * (FileService::scopeAccessible: every conversation of the file is one
     * they can view, which covers their mailboxes and "see only assigned").
     * If Client Files' code cannot be loaded, non-admins see nothing.
     */
    public function dueDates(Filters $f, $user)
    {
        $missing = $this->svc->fileReportMissing('duedates');
        if ($missing === null) {
            return null;
        }
        if (!$user->isAdmin() && !$this->svc->fileAccessRuleAvailable()) {
            $missing[] = 'Modules\\ClientFiles\\Services\\FileService';
        }
        if ($missing) {
            return ['missing' => $missing];
        }
        $stages = $this->stages();
        $finalIds = $this->finalIds($stages);
        $today = $this->today($f);

        $q = \DB::table('cf_files')->whereNull('cf_files.closed_at');
        if ($finalIds) {
            $q->whereNotIn('cf_files.stage_id', $finalIds);
        }
        if (!$user->isAdmin()) {
            $this->scopeAccessible($q, $user, \DB::getTablePrefix() !== '');
        }
        if ($f->mailboxId) {
            $mb = $f->mailboxId;
            $q->whereExists(function ($s) use ($mb) {
                $s->from('cf_file_conversations as fm')
                    ->join('conversations as cm', 'cm.id', '=', 'fm.conversation_id')
                    ->whereColumn('fm.file_id', 'cf_files.id')
                    ->where('cm.mailbox_id', $mb)
                    ->select('fm.file_id');
            });
        }
        $files = $q->orderBy('cf_files.id')
            ->get(['cf_files.id', 'cf_files.label', 'cf_files.customer_id', 'cf_files.stage_id', 'cf_files.owner_user_id', 'cf_files.due_date']);

        $empty = array_fill_keys(Stats::DUE_BUCKETS, 0);
        $byStage = [];
        foreach ($stages as $id => $s) {
            if (!$s['final']) {
                $byStage[$id] = ['stage_id' => $id, 'stage' => $s['name'], 'counts' => $empty, 'total' => 0];
            }
        }
        $totals = $empty;
        $dated = [];
        foreach ($files as $r) {
            $due = $r->due_date === null ? null : substr((string) $r->due_date, 0, 10);
            $b = Stats::dueBucket($due, $today);
            $totals[$b]++;
            $sid = (int) $r->stage_id;
            if (!isset($byStage[$sid])) {
                $byStage[$sid] = ['stage_id' => $sid, 'stage' => __('Stage #:id', ['id' => $sid]), 'counts' => $empty, 'total' => 0];
            }
            $byStage[$sid]['counts'][$b]++;
            $byStage[$sid]['total']++;
            if ($due !== null) {
                $r->due = $due;
                $r->days = Stats::daysLeft($due, $today);
                $r->bucket = $b;
                $dated[] = $r;
            }
        }
        usort($dated, function ($a, $b) {
            return [$a->due, (int) $a->id] <=> [$b->due, (int) $b->id];
        });
        $dated = array_slice($dated, 0, self::URGENT_LIMIT);

        $customers = \App\Customer::whereIn('id', array_filter(array_column($dated, 'customer_id')))->get()->keyBy('id');
        $owners = \App\User::whereIn('id', array_filter(array_column($dated, 'owner_user_id')))->get()->keyBy('id');
        $urgent = [];
        foreach ($dated as $r) {
            $c = $customers->get($r->customer_id);
            $o = $r->owner_user_id ? $owners->get($r->owner_user_id) : null;
            $urgent[] = [
                'file_id' => (int) $r->id,
                'label' => (string) $r->label,
                'customer' => $c ? (string) $c->getFullName(true) : 'Customer #' . $r->customer_id,
                'stage' => $byStage[(int) $r->stage_id]['stage'],
                'owner' => $o ? $o->getFullName() : '',
                'due' => $r->due,
                'days' => $r->days,
                'bucket' => $r->bucket,
            ];
        }

        return [
            'stages' => array_values($byStage),
            'totals' => $totals,
            'open_files' => array_sum($totals),
            'urgent' => $urgent,
            'today' => $today,
            'scoped' => !$user->isAdmin(),
        ];
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Services;

use App\Conversation;
use App\Thread;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Report queries. Every conversation query goes through scoped(), which limits
 * it to the mailboxes in Filters::$mailboxIds. Counting and grouping happen in
 * SQL; medians and percentiles are computed in PHP by Stats because portable
 * SQL (MySQL 5.x and MariaDB alike) has no percentile function.
 */
class ReportService
{
    /** @var Carbon|null Fixed "now" for tests; null means the real clock. */
    protected $now = null;

    /** @var bool|null Override for the ClientFiles table check; null means ask the database. */
    protected $clientFilesOverride = null;

    /** @var array|null Override for the ClientFiles column listing; null means ask the database. */
    protected $clientFilesColumnsOverride = null;

    /** @var array Overrides for table checks, [table => bool]; missing keys ask the database. */
    protected $tablesOverride = [];

    /** @var array Overrides for column listings of tables other than cf_files and cf_stages. */
    protected $columnsOverride = [];

    /** @var bool|null Override for "is the Client Files access rule loaded"; null means check the class. */
    protected $accessRuleOverride = null;

    public function setNow(?Carbon $now)
    {
        $this->now = $now ? $now->copy() : null;
        return $this;
    }

    public function now()
    {
        return $this->now ? $this->now->copy() : Carbon::now();
    }

    /** Now as a database timestamp string in the app timezone. */
    protected function nowDb()
    {
        return $this->now()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    public function setClientFilesAvailable(?bool $available)
    {
        $this->clientFilesOverride = $available;
        return $this;
    }

    /** True when the ClientFiles module's tables are present. The module is never required. */
    public function clientFilesAvailable()
    {
        if ($this->clientFilesOverride !== null) {
            return $this->clientFilesOverride;
        }
        return \Schema::hasTable('cf_files') && \Schema::hasTable('cf_stages');
    }

    public function filters(Request $request, $user)
    {
        return Filters::fromRequest($request, $user, $this->now());
    }

    /**
     * Published, non-spam conversations in the filter's mailboxes.
     * Deleted and draft conversations never count.
     */
    protected function scoped(Filters $f, $alias = 'conversations')
    {
        $q = \DB::table('conversations as ' . $alias)
            ->whereIn($alias . '.mailbox_id', $f->mailboxIds)
            ->where($alias . '.state', Conversation::STATE_PUBLISHED)
            ->where($alias . '.status', '!=', Conversation::STATUS_SPAM);
        // "User can see only assigned conversations": the same rule as core's
        // ConversationPolicy::checkIsOnlyAssigned, assigned to or created by the user.
        if ($f->onlyAssignedUserId !== null) {
            $uid = $f->onlyAssignedUserId;
            $q->where(function ($w) use ($alias, $uid) {
                $w->where($alias . '.user_id', $uid)
                    ->orWhere($alias . '.created_by_user_id', $uid);
            });
        }
        return $q;
    }

    /**
     * A column reference for a raw SQL fragment, quoted and with the table
     * prefix (DB_TABLE_PREFIX) applied the same way the query builder applies
     * it to table aliases. Never write "c.created_at" by hand inside DB::raw.
     */
    protected function col($column)
    {
        return \DB::connection()->getQueryGrammar()->wrap($column);
    }

    /** Seconds from $from to $to, both database timestamps in the app timezone. */
    protected function secondsBetween($from, $to)
    {
        $tz = config('app.timezone');
        return Carbon::parse($to, $tz)->getTimestamp() - Carbon::parse($from, $tz)->getTimestamp();
    }

    /** Converts a database timestamp (app timezone) to a Y-m-d day in the viewer's timezone. */
    protected function dayOf($ts, Filters $f)
    {
        return Carbon::parse($ts, config('app.timezone'))->setTimezone($f->tz)->format('Y-m-d');
    }

    /**
     * Volume: conversations created and closed per day.
     * Created = created_at in the range. Closed = status is Closed now and closed_at
     * in the range (a conversation reopened since is not counted as closed).
     * Days are cut in the viewer's timezone, so timestamps are bucketed in PHP.
     */
    public function volume(Filters $f)
    {
        $days = [];
        foreach ($f->days() as $d) {
            $days[$d] = ['date' => $d, 'created' => 0, 'closed' => 0];
        }

        $created = $this->scoped($f, 'c')
            ->whereBetween('c.created_at', [$f->fromDb(), $f->toDb()])
            ->pluck('c.created_at');
        foreach ($created as $ts) {
            $d = $this->dayOf($ts, $f);
            if (isset($days[$d])) {
                $days[$d]['created']++;
            }
        }

        $closed = $this->scoped($f, 'c')
            ->where('c.status', Conversation::STATUS_CLOSED)
            ->whereNotNull('c.closed_at')
            ->whereBetween('c.closed_at', [$f->fromDb(), $f->toDb()])
            ->pluck('c.closed_at');
        foreach ($closed as $ts) {
            $d = $this->dayOf($ts, $f);
            if (isset($days[$d])) {
                $days[$d]['closed']++;
            }
        }

        $days = array_values($days);
        return [
            'days' => $days,
            'total_created' => array_sum(array_column($days, 'created')),
            'total_closed' => array_sum(array_column($days, 'closed')),
            'max' => max(array_merge([0], array_column($days, 'created'), array_column($days, 'closed'))),
        ];
    }

    /**
     * Seconds from creation to the first reply, one value per customer-started
     * conversation created in the range that has a reply. See README for the
     * exact definition of "first reply".
     *
     * @return array ['seconds' => int[], 'awaiting' => int]
     */
    public function firstReplySeconds(Filters $f)
    {
        $rows = $this->scoped($f, 'c')
            ->leftJoin('threads as t', function ($j) {
                $j->on('t.conversation_id', '=', 'c.id')
                    ->where('t.type', '=', Thread::TYPE_MESSAGE)
                    ->where('t.state', '=', Thread::STATE_PUBLISHED)
                    ->whereNotNull('t.created_by_user_id');
            })
            ->where('c.source_via', Thread::PERSON_CUSTOMER)
            ->whereBetween('c.created_at', [$f->fromDb(), $f->toDb()])
            ->groupBy('c.id', 'c.created_at')
            ->select('c.id', 'c.created_at')
            ->selectRaw('MIN(' . $this->col('t.created_at') . ') as first_at')
            ->get();

        $seconds = [];
        $awaiting = 0;
        foreach ($rows as $r) {
            if ($r->first_at === null) {
                $awaiting++;
            } else {
                // A reply stamped before the conversation (clock skew on import) counts as instant.
                $seconds[] = max(0, $this->secondsBetween($r->created_at, $r->first_at));
            }
        }
        return ['seconds' => $seconds, 'awaiting' => $awaiting];
    }

    /**
     * Seconds from creation to closing, one value per conversation closed in the
     * range that is still closed now.
     */
    public function closeSeconds(Filters $f)
    {
        return $this->scoped($f, 'c')
            ->where('c.status', Conversation::STATUS_CLOSED)
            ->whereNotNull('c.closed_at')
            ->whereBetween('c.closed_at', [$f->fromDb(), $f->toDb()])
            ->get(['c.created_at', 'c.closed_at'])
            ->map(function ($r) {
                return max(0, $this->secondsBetween($r->created_at, $r->closed_at));
            })->all();
    }

    public function responseTimes(Filters $f)
    {
        $fr = $this->firstReplySeconds($f);
        $close = $this->closeSeconds($f);
        return [
            'first_reply' => [
                'count' => count($fr['seconds']),
                'awaiting' => $fr['awaiting'],
                'median_hours' => Stats::hours(Stats::median($fr['seconds'])),
                'p90_hours' => Stats::hours(Stats::percentile($fr['seconds'], 90)),
            ],
            'close' => [
                'count' => count($close),
                'median_hours' => Stats::hours(Stats::median($close)),
            ],
        ];
    }

    /**
     * Workload by person (admin only). Per user:
     * - assigned: conversations assigned to them now with status Active or Pending;
     * - replies: replies they sent in the range;
     * - closed: conversations they closed in the range that are still closed.
     */
    public function workload(Filters $f)
    {
        $assigned = $this->scoped($f, 'c')
            ->whereIn('c.status', [Conversation::STATUS_ACTIVE, Conversation::STATUS_PENDING])
            ->whereNotNull('c.user_id')
            ->groupBy('c.user_id')
            ->select('c.user_id as uid', \DB::raw('COUNT(*) as n'))
            ->pluck('n', 'uid')->all();

        $replies = $this->scoped($f, 'c')
            ->join('threads as t', 't.conversation_id', '=', 'c.id')
            ->where('t.type', Thread::TYPE_MESSAGE)
            ->where('t.state', Thread::STATE_PUBLISHED)
            ->whereNotNull('t.created_by_user_id')
            ->whereBetween('t.created_at', [$f->fromDb(), $f->toDb()])
            ->groupBy('t.created_by_user_id')
            ->select('t.created_by_user_id as uid', \DB::raw('COUNT(*) as n'))
            ->pluck('n', 'uid')->all();

        $closed = $this->scoped($f, 'c')
            ->where('c.status', Conversation::STATUS_CLOSED)
            ->whereNotNull('c.closed_by_user_id')
            ->whereBetween('c.closed_at', [$f->fromDb(), $f->toDb()])
            ->groupBy('c.closed_by_user_id')
            ->select('c.closed_by_user_id as uid', \DB::raw('COUNT(*) as n'))
            ->pluck('n', 'uid')->all();

        $ids = array_unique(array_merge(array_keys($assigned), array_keys($replies), array_keys($closed)));
        $users = \App\User::where(function ($q) use ($ids) {
            $q->where('status', '!=', \App\User::STATUS_DELETED);
            if ($ids) {
                $q->orWhereIn('id', $ids);
            }
        })->get();

        $rows = [];
        foreach ($users as $u) {
            $rows[] = [
                'user_id' => (int) $u->id,
                'name' => $u->getFullName(),
                'email' => (string) $u->email,
                'assigned' => (int) ($assigned[$u->id] ?? 0),
                'replies' => (int) ($replies[$u->id] ?? 0),
                'closed' => (int) ($closed[$u->id] ?? 0),
            ];
        }
        usort($rows, function ($a, $b) {
            return [mb_strtolower($a['name']), $a['user_id']] <=> [mb_strtolower($b['name']), $b['user_id']];
        });
        return $rows;
    }

    /**
     * Top customers by number of conversations created in the range.
     * Ties are broken by customer id so the order is stable.
     */
    public function busiestCustomers(Filters $f, $limit = 10)
    {
        $counts = $this->scoped($f, 'c')
            ->whereNotNull('c.customer_id')
            ->whereBetween('c.created_at', [$f->fromDb(), $f->toDb()])
            ->groupBy('c.customer_id')
            ->select('c.customer_id', \DB::raw('COUNT(*) as n'))
            ->orderBy('n', 'desc')
            ->orderBy('c.customer_id', 'asc')
            ->limit(max(1, min(100, (int) $limit)))
            ->get();

        $customers = \App\Customer::whereIn('id', $counts->pluck('customer_id')->all())->get()->keyBy('id');
        $rows = [];
        foreach ($counts as $r) {
            $c = $customers->get($r->customer_id);
            $rows[] = [
                'customer_id' => (int) $r->customer_id,
                'name' => $c ? (string) $c->getFullName(true) : 'Customer #' . $r->customer_id,
                'email' => $c ? (string) $c->getMainEmail() : '',
                'conversations' => (int) $r->n,
            ];
        }
        return $rows;
    }

    /**
     * Columns of the ClientFiles tables this report cannot work without.
     * cf_files.owner_user_id and cf_files.stage_changed_at are optional.
     */
    const CF_REQUIRED = [
        'cf_stages' => ['id', 'name', 'position'],
        'cf_files' => ['id', 'customer_id', 'label', 'stage_id', 'closed_at', 'created_at'],
    ];

    /**
     * Client files snapshot (admin only, needs the ClientFiles tables).
     * Counts open files (closed_at empty) per stage, the average days they have
     * spent in their current stage, and lists files in their stage for
     * $f->stuckDays days or more.
     *
     * Returns null when ClientFiles is not installed, and ['missing' => [...]]
     * when its tables lack a required column (see CF_REQUIRED). Optional
     * columns that are missing are never queried.
     */
    public function clientFiles(Filters $f)
    {
        if (!$this->clientFilesAvailable()) {
            return null;
        }
        $missing = $this->clientFilesMissingColumns();
        if ($missing) {
            return ['missing' => $missing];
        }
        $cols = $this->clientFilesColumns();
        $hasChanged = in_array('stage_changed_at', $cols['cf_files'], true);
        $hasOwner = in_array('owner_user_id', $cols['cf_files'], true);
        $since = $hasChanged
            ? 'COALESCE(' . $this->col('f.stage_changed_at') . ', ' . $this->col('f.created_at') . ')'
            : $this->col('f.created_at');

        $stages = \DB::table('cf_stages as s')
            ->orderBy('s.position')->orderBy('s.id')
            ->get(['s.id', 's.name']);
        $stageNames = [];
        foreach ($stages as $s) {
            $stageNames[(int) $s->id] = (string) $s->name;
        }

        $files = \DB::table('cf_files as f')
            ->whereNull('f.closed_at')
            ->select('f.id', 'f.label', 'f.customer_id', 'f.stage_id')
            ->selectRaw($since . ' as since')
            ->orderByRaw($since . ' asc')->orderBy('f.id');
        if ($hasOwner) {
            $files->addSelect('f.owner_user_id');
        }
        $files = $files->get();

        // Ages are worked out in PHP so the SQL stays free of date functions.
        $tz = config('app.timezone');
        $nowTs = $this->now()->getTimestamp();
        $cutoff = $this->now()->subDays($f->stuckDays)->setTimezone($tz)->format('Y-m-d H:i:s');
        $perStage = [];
        $stuck = [];
        foreach ($files as $r) {
            $secs = $r->since === null ? 0 : $nowTs - Carbon::parse($r->since, $tz)->getTimestamp();
            $perStage[(int) $r->stage_id][] = $secs;
            if ($r->since !== null && (string) $r->since <= $cutoff) {
                $r->secs = $secs;
                $stuck[] = $r;
            }
        }

        $stageRows = [];
        foreach ($stageNames as $id => $name) {
            $secs = $perStage[$id] ?? [];
            $stageRows[] = [
                'stage_id' => $id,
                'stage' => $name,
                'open_files' => count($secs),
                'avg_days' => $secs ? Stats::days(max(0, array_sum($secs) / count($secs))) : null,
            ];
        }

        $customers = \App\Customer::whereIn('id', array_filter(array_column($stuck, 'customer_id')))->get()->keyBy('id');
        $owners = $hasOwner
            ? \App\User::whereIn('id', array_filter(array_column($stuck, 'owner_user_id')))->get()->keyBy('id')
            : collect();
        $stuckRows = [];
        foreach ($stuck as $r) {
            $c = $customers->get($r->customer_id);
            $o = $hasOwner ? $owners->get($r->owner_user_id) : null;
            $stuckRows[] = [
                'file_id' => (int) $r->id,
                'label' => (string) $r->label,
                'customer' => $c ? (string) $c->getFullName(true) : 'Customer #' . $r->customer_id,
                'stage' => $stageNames[(int) $r->stage_id] ?? '',
                'owner' => $o ? $o->getFullName() : '',
                'days' => intdiv(max(0, (int) $r->secs), 86400),
            ];
        }

        $open = array_sum(array_column($stageRows, 'open_files'));
        return [
            'stages' => $stageRows,
            'stuck' => $stuckRows,
            'open_files' => $open,
            'stuck_days' => $f->stuckDays,
            'has_owner' => $hasOwner,
            'has_stage_changed' => $hasChanged,
        ];
    }

    /**
     * Inject the ClientFiles column listing (tests), as
     * ['cf_files' => [...], 'cf_stages' => [...]]. Null means ask the database.
     */
    public function setClientFilesColumns(?array $columns)
    {
        $this->clientFilesColumnsOverride = $columns;
        return $this;
    }

    /** Column names of cf_files and cf_stages. */
    public function clientFilesColumns()
    {
        if ($this->clientFilesColumnsOverride !== null) {
            return $this->clientFilesColumnsOverride + ['cf_files' => [], 'cf_stages' => []];
        }
        return [
            'cf_files' => \Schema::getColumnListing('cf_files'),
            'cf_stages' => \Schema::getColumnListing('cf_stages'),
        ];
    }

    /** Required ClientFiles columns that are missing, as "table.column". */
    public function clientFilesMissingColumns()
    {
        $cols = $this->clientFilesColumns();
        $missing = [];
        foreach (self::CF_REQUIRED as $table => $required) {
            foreach ($required as $c) {
                if (!in_array($c, $cols[$table], true)) {
                    $missing[] = $table . '.' . $c;
                }
            }
        }
        return $missing;
    }

    /** Inject whether a table exists (tests). Null forgets the override. */
    public function setTableAvailable($table, ?bool $available)
    {
        if ($available === null) {
            unset($this->tablesOverride[$table]);
        } else {
            $this->tablesOverride[$table] = $available;
        }
        return $this;
    }

    /** Inject the column listing of a table other than cf_files and cf_stages (tests). */
    public function setTableColumns($table, ?array $columns)
    {
        if ($columns === null) {
            unset($this->columnsOverride[$table]);
        } else {
            $this->columnsOverride[$table] = $columns;
        }
        return $this;
    }

    public function setFileAccessRuleAvailable(?bool $available)
    {
        $this->accessRuleOverride = $available;
        return $this;
    }

    /** True when Client Files' own access rule (FileService::scopeAccessible) can be called. */
    public function fileAccessRuleAvailable()
    {
        if ($this->accessRuleOverride !== null) {
            return $this->accessRuleOverride;
        }
        return class_exists('Modules\\ClientFiles\\Services\\FileService')
            && method_exists('Modules\\ClientFiles\\Services\\FileService', 'scopeAccessible');
    }

    protected function tableAvailable($table)
    {
        if (array_key_exists($table, $this->tablesOverride)) {
            return $this->tablesOverride[$table];
        }
        return \Schema::hasTable($table);
    }

    /** Column names of a table, through the same overrides the report checks use. */
    public function tableColumns($table)
    {
        return $this->columnsOf($table);
    }

    protected function columnsOf($table)
    {
        if ($table === 'cf_files' || $table === 'cf_stages') {
            return $this->clientFilesColumns()[$table];
        }
        if (array_key_exists($table, $this->columnsOverride)) {
            return $this->columnsOverride[$table];
        }
        return \Schema::getColumnListing($table);
    }

    /**
     * What a client file report (FileReports::NEEDS) needs that this
     * database does not have: null when Client Files is not installed at all,
     * otherwise a list of "table (table)" and "table.column" entries, empty
     * when everything is there. Columns of a missing table are not listed.
     */
    public function fileReportMissing($report)
    {
        if (!$this->clientFilesAvailable()) {
            return null;
        }
        $missing = [];
        foreach (FileReports::NEEDS[$report] as $table => $cols) {
            if ($table !== 'cf_files' && $table !== 'cf_stages' && !$this->tableAvailable($table)) {
                $missing[] = $table . ' (table)';
                continue;
            }
            $have = $this->columnsOf($table);
            foreach ($cols as $c) {
                if (!in_array($c, $have, true)) {
                    $missing[] = $table . '.' . $c;
                }
            }
        }
        return $missing;
    }

    /** col() for FileReports. */
    public function colRef($column)
    {
        return $this->col($column);
    }

    public function timeInStages(Filters $f)
    {
        return (new FileReports($this))->timeInStages($f);
    }

    public function capacity(Filters $f)
    {
        return (new FileReports($this))->capacity($f);
    }

    public function dueDates(Filters $f, $user)
    {
        return (new FileReports($this))->dueDates($f, $user);
    }
}

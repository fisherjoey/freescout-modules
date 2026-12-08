<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Reports\Services\Csv;
use Modules\Reports\Services\Filters;
use Modules\Reports\Services\ReportService;

class ReportsController extends Controller
{
    const REPORTS = [
        'volume' => 'Volume',
        'response' => 'Response times',
        'workload' => 'Workload by person',
        'customers' => 'Busiest customers',
        'clientfiles' => 'Client files',
        'stages' => 'Time in stages',
        'capacity' => 'Capacity by person',
        'duedates' => 'Due dates',
    ];

    const ADMIN_ONLY = ['workload', 'clientfiles', 'stages', 'capacity'];

    /** Client file reports: no conversation summary tiles; null data means Client Files is not installed. */
    const FILE_REPORTS = ['clientfiles', 'stages', 'capacity', 'duedates'];

    /** Reports that are a snapshot of right now and ignore the period. */
    const SNAPSHOTS = ['clientfiles', 'duedates'];

    protected function service()
    {
        return app(ReportService::class);
    }

    public function index(Request $request)
    {
        return $this->show($request, 'volume');
    }

    public function show(Request $request, $report)
    {
        $user = auth()->user();
        $this->authorizeReport($report, $user);
        $svc = $this->service();
        $filters = $svc->filters($request, $user);

        $data = $this->compute($report, $filters, $user);
        if (in_array($report, self::FILE_REPORTS, true) && $data === null) {
            $data = ['unavailable' => true];
        }

        $tabs = [];
        foreach (self::REPORTS as $key => $label) {
            if (in_array($key, self::ADMIN_ONLY, true) && !$user->isAdmin()) {
                continue;
            }
            $tabs[$key] = $label;
        }

        $mailboxes = \App\Mailbox::whereIn('id', $filters->allowedMailboxIds)->orderBy('name')->get(['id', 'name']);

        return view('reports::report', [
            'report' => $report,
            'title' => self::REPORTS[$report],
            'tabs' => $tabs,
            'filters' => $filters,
            'mailboxes' => $mailboxes,
            'presets' => Filters::PRESETS,
            'presetRanges' => in_array($report, self::SNAPSHOTS, true) ? [] : $this->presetRanges($user),
            'summary' => in_array($report, self::FILE_REPORTS, true) ? null : $this->summary($report, $data, $filters),
            'data' => $data,
        ]);
    }

    /**
     * Headline numbers shown above every period report. They come from the
     * same service methods as the Volume and Response times reports, so they
     * always agree with them (and with the CSV files).
     */
    protected function summary($report, $data, Filters $filters)
    {
        $svc = $this->service();
        $volume = $report === 'volume' ? $data : $svc->volume($filters);
        $response = $report === 'response' ? $data : $svc->responseTimes($filters);
        return [
            'created' => $volume['total_created'],
            'closed' => $volume['total_closed'],
            'median_first_reply' => $response['first_reply']['median_hours'],
            'replied' => $response['first_reply']['count'],
            'awaiting' => $response['first_reply']['awaiting'],
        ];
    }

    /**
     * The dates each period preset stands for today, so the page can fill in
     * the From and To boxes when a preset is picked. Built with the same
     * Filters code the report itself uses.
     */
    protected function presetRanges($user)
    {
        $out = [];
        foreach (array_keys(Filters::PRESETS) as $key) {
            if ($key === 'custom') {
                continue;
            }
            $f = $this->service()->filters(new Request(['preset' => $key]), $user);
            $out[$key] = ['from' => $f->from->format('Y-m-d'), 'to' => $f->to->format('Y-m-d')];
        }
        return $out;
    }

    public function csv(Request $request, $report)
    {
        $user = auth()->user();
        $this->authorizeReport($report, $user);
        $filters = $this->service()->filters($request, $user);
        $data = $this->compute($report, $filters, $user);
        // Client files: null when the module is not installed, 'missing' when its
        // tables lack columns this report needs. Neither has rows to export.
        if ($data === null || isset($data['missing'])) {
            abort(404);
        }

        $part = $request->input('part');
        list($header, $rows, $name) = $this->table($report, $data, is_string($part) ? $part : '');

        $filename = $report === 'duedates'
            ? 'report-' . $name . '-' . $data['today'] . '.csv'
            : 'report-' . $name . '-' . $filters->from->format('Y-m-d') . '-to-' . $filters->to->format('Y-m-d') . '.csv';
        return response(Csv::build($header, $rows), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    protected function compute($report, Filters $filters, $user = null)
    {
        $svc = $this->service();
        switch ($report) {
            case 'volume':
                return $svc->volume($filters);
            case 'response':
                return $svc->responseTimes($filters);
            case 'workload':
                return $svc->workload($filters);
            case 'customers':
                return $svc->busiestCustomers($filters);
            case 'clientfiles':
                return $svc->clientFiles($filters);
            case 'stages':
                return $svc->timeInStages($filters);
            case 'capacity':
                return $svc->capacity($filters);
            case 'duedates':
                return $svc->dueDates($filters, $user ?: auth()->user());
        }
        abort(404);
    }

    /** Header and rows of a report as a flat table, for CSV. */
    protected function table($report, $data, $part = '')
    {
        switch ($report) {
            case 'volume':
                return [['Date', 'Created', 'Closed'], array_map(function ($d) {
                    return [$d['date'], $d['created'], $d['closed']];
                }, $data['days']), 'volume'];
            case 'response':
                $fr = $data['first_reply'];
                $cl = $data['close'];
                return [['Metric', 'Hours', 'Conversations'], [
                    ['Time to first reply, median', $fr['median_hours'], $fr['count']],
                    ['Time to first reply, 90th percentile', $fr['p90_hours'], $fr['count']],
                    ['Awaiting first reply', null, $fr['awaiting']],
                    ['Time to close, median', $cl['median_hours'], $cl['count']],
                ], 'response-times'];
            case 'workload':
                return [['User', 'Email', 'Assigned now', 'Replies sent', 'Closed'], array_map(function ($r) {
                    return [$r['name'], $r['email'], $r['assigned'], $r['replies'], $r['closed']];
                }, $data), 'workload'];
            case 'customers':
                return [['Customer', 'Email', 'Conversations'], array_map(function ($r) {
                    return [$r['name'], $r['email'], $r['conversations']];
                }, $data), 'busiest-customers'];
            case 'clientfiles':
                if ($part === 'stuck') {
                    return [['File', 'Customer', 'Stage', 'Owner', 'Days in stage'], array_map(function ($r) {
                        return [$r['label'], $r['customer'], $r['stage'], $r['owner'], $r['days']];
                    }, $data['stuck']), 'client-files-stuck'];
                }
                return [['Stage', 'Open files', 'Average days in stage'], array_map(function ($r) {
                    return [$r['stage'], $r['open_files'], $r['avg_days']];
                }, $data['stages']), 'client-files'];
            case 'stages':
                return [['Stage', 'Finished visits', 'Median days', '90th percentile days', 'Still in stage', 'Average days so far', 'Slowest stage'], array_map(function ($r) use ($data) {
                    return [$r['stage'], $r['visits'], $r['median_days'], $r['p90_days'], $r['open'], $r['open_avg_days'], $r['stage_id'] === $data['slowest'] ? 'Yes' : ''];
                }, $data['stages']), 'time-in-stages'];
            case 'capacity':
                if ($part === 'weeks') {
                    $stage = $data['peak']['stage'] ? $data['peak']['stage']['name'] : '';
                    return [['Week starting', 'Files entering ' . $stage], array_map(function ($w) {
                        return [$w['start'], $w['files']];
                    }, $data['peak']['weeks']), 'peak-weeks'];
                }
                return [['Person', 'Email', 'Open files', 'Late', 'Due within 7 days', 'Average days in current stage', 'Files completed', 'Stages finished', 'Median days per stage'],
                    array_map(function ($r) {
                        return [$r['name'], $r['email'], $r['open'], $r['late'], $r['due_soon'], $r['avg_stage_days'], $r['completed'], $r['stages_done'], $r['median_stage_days']];
                    }, array_merge($data['rows'], [$data['unassigned']])), 'capacity'];
            case 'duedates':
                if ($part === 'urgent') {
                    return [['File', 'Client', 'Stage', 'Owner', 'Due date', 'Days left', 'Status'], array_map(function ($r) {
                        return [$r['label'], $r['customer'], $r['stage'], $r['owner'], $r['due'], $r['days'], self::dueText($r['days'])];
                    }, $data['urgent']), 'due-dates-urgent'];
                }
                return [['Stage', 'Late', 'Due in 7 days', 'Due in 8 to 30 days', 'Later', 'No due date', 'Total'], array_map(function ($r) {
                    $c = $r['counts'];
                    return [$r['stage'], $c['late'], $c['week'], $c['month'], $c['later'], $c['none'], $r['total']];
                }, $data['stages']), 'due-dates'];
        }
        abort(404);
    }

    /** "3 days late", "Due today", "Due in 1 day": the days-left wording used on the page and in the CSV. */
    public static function dueText($days)
    {
        if ($days === null) {
            return __('No due date');
        }
        if ($days < 0) {
            return $days === -1 ? __('1 day late') : __(':n days late', ['n' => -$days]);
        }
        if ($days === 0) {
            return __('Due today');
        }
        return $days === 1 ? __('Due in 1 day') : __('Due in :n days', ['n' => $days]);
    }

    protected function authorizeReport($report, $user)
    {
        if (!array_key_exists($report, self::REPORTS)) {
            abort(404);
        }
        if (in_array($report, self::ADMIN_ONLY, true) && !$user->isAdmin()) {
            abort(403);
        }
    }
}

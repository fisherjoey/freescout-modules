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
    ];

    const ADMIN_ONLY = ['workload', 'clientfiles'];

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

        $data = $this->compute($report, $filters);
        if ($report === 'clientfiles' && $data === null) {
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
            'data' => $data,
        ]);
    }

    public function csv(Request $request, $report)
    {
        $user = auth()->user();
        $this->authorizeReport($report, $user);
        $filters = $this->service()->filters($request, $user);
        $data = $this->compute($report, $filters);
        // Client files: null when the module is not installed, 'missing' when its
        // tables lack columns this report needs. Neither has rows to export.
        if ($data === null || isset($data['missing'])) {
            abort(404);
        }

        $part = $request->input('part');
        list($header, $rows, $name) = $this->table($report, $data, is_string($part) ? $part : '');

        $filename = 'report-' . $name . '-' . $filters->from->format('Y-m-d') . '-to-' . $filters->to->format('Y-m-d') . '.csv';
        return response(Csv::build($header, $rows), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    protected function compute($report, Filters $filters)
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
        }
        abort(404);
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

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Audit\Services\AccessLogger;
use Modules\Audit\Services\Csv;
use Modules\Audit\Services\Settings;

class AuditController extends Controller
{
    use AdminOnly;

    public function log(Request $request)
    {
        $this->requireAdmin();
        $filters = AccessLogger::filters($request->query());
        $rows = AccessLogger::query($filters)->paginate((int) config('audit.per_page', 50))->appends($filters);

        return view('audit::log', [
            'rows' => $rows,
            'filters' => $filters,
            'users' => \App\User::orderBy('first_name')->orderBy('last_name')->get(),
            'log_days' => Settings::logRetentionDays(),
            'min_days' => Settings::minLogDays(),
        ]);
    }

    public function logCsv(Request $request)
    {
        $user = $this->requireAdmin();
        $filters = AccessLogger::filters($request->query());
        $rows = AccessLogger::query($filters)->limit((int) config('audit.csv_max_rows', 100000))->get();

        $body = Csv::build(AccessLogger::csvHeader(), $rows->map(function ($r) {
            return AccessLogger::csvRow($r);
        }));
        AccessLogger::recordExport($user, 'Access log CSV', $rows->count(), $request->ip());

        return Csv::response('access-log-' . date('Y-m-d') . '.csv', $body);
    }

    public function saveLogSettings(Request $request)
    {
        $this->requireAdmin();
        $days = $request->input('log_retention_days');
        if (!is_string($days) || !ctype_digit(trim($days))) {
            return redirect()->route('audit.log')->with('flash_error', __('Enter a number of days.'));
        }
        $saved = Settings::setLogRetentionDays((int) $days);
        return redirect()->route('audit.log')->with('flash_success', __('Access log rows are kept for :days days.', ['days' => $saved]));
    }
}

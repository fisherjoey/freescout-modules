<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Audit\Entities\Purge;
use Modules\Audit\Services\AccessLogger;
use Modules\Audit\Services\Csv;
use Modules\Audit\Services\PurgeRefused;
use Modules\Audit\Services\Retention;
use Modules\Audit\Services\Settings;

class RetentionController extends Controller
{
    use AdminOnly;

    public function index(Request $request)
    {
        $this->requireAdmin();
        $years = Settings::retentionYears();
        $data = [
            'years' => $years,
            'cutoff' => Retention::cutoff($years),
            'client_files' => Retention::hasClientFiles(),
            'purges' => Purge::orderBy('id', 'desc')->limit(50)->get(),
            'cap' => Retention::cap(),
            'groups' => [],
            'total' => 0,
            'plan' => null,
            'files' => [],
            'files_count' => 0,
        ];
        if ($years) {
            $data['groups'] = Retention::byMailbox();
            $data['total'] = array_sum(array_column($data['groups'], 'count'));
            $plan = Retention::plan();
            unset($plan['ids']);
            $data['plan'] = $plan;
            $data['files'] = Retention::closedFiles();
            $data['files_count'] = Retention::closedFilesCount();
        }
        return view('audit::retention', $data);
    }

    public function csv(Request $request)
    {
        $user = $this->requireAdmin();
        if (!Settings::retentionYears()) {
            return redirect()->route('audit.retention')->with('flash_error', __('Set a retention period first.'));
        }
        $rows = Retention::csvRows();
        $body = Csv::build(Retention::csvHeader(), $rows);
        AccessLogger::recordExport($user, 'Retention report CSV, ' . Settings::retentionYears() . ' years', count($rows), $request->ip());
        return Csv::response('retention-eligible-' . date('Y-m-d') . '.csv', $body);
    }

    public function saveSettings(Request $request)
    {
        $this->requireAdmin();
        $years = $request->input('retention_years', '');
        if (!is_string($years) && $years !== null) {
            return redirect()->route('audit.retention')->with('flash_error', __('Enter a whole number of years, or leave it empty to turn the report off.'));
        }
        $years = trim((string) $years);
        if ($years !== '' && !ctype_digit($years)) {
            return redirect()->route('audit.retention')->with('flash_error', __('Enter a whole number of years, or leave it empty to turn the report off.'));
        }
        $saved = Settings::setRetentionYears($years === '' ? null : (int) $years);
        $msg = $saved ? __('Retention period set to :n years.', ['n' => $saved]) : __('Retention period cleared. The report is off.');
        return redirect()->route('audit.retention')->with('flash_success', $msg);
    }

    public function purge(Request $request)
    {
        $user = $this->requireAdmin();
        // Only a plain string counts; anything else is treated as missing.
        $str = function ($k) use ($request) {
            $v = $request->input($k);
            return is_string($v) ? $v : null;
        };
        try {
            $summary = Retention::purge(
                $user,
                $str('phrase'),
                $str('expected_count'),
                $str('fingerprint'),
                $request->ip(),
                $str('remove_access_log') === '1'
            );
        } catch (PurgeRefused $e) {
            return redirect()->route('audit.retention')->with('flash_error', $e->getMessage());
        }
        $skipped = Retention::skippedText($summary);
        if ($summary->outcome !== Purge::OUTCOME_DONE) {
            return redirect()->route('audit.retention')->with('flash_error', trim(__('The purge stopped after :n conversations. See the application log.', ['n' => $summary->purged_count]) . ' ' . $skipped));
        }
        return redirect()->route('audit.retention')->with('flash_success', trim(__('Deleted :n conversations for good.', ['n' => $summary->purged_count]) . ' ' . $skipped));
    }
}

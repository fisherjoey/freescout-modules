<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\FileAlerts\Services\Bridge;
use Modules\FileAlerts\Services\Digest;
use Modules\FileAlerts\Services\Settings;

/** Files > Alerts: admin settings, the test digest, and the last run. Admins only. */
class AlertsController extends Controller
{
    public function index()
    {
        $this->requireAdmin();
        return view('filealerts::settings', [
            'ready' => Bridge::ready(),
            'has_due' => Bridge::hasDueDates(),
            'has_history' => Bridge::hasHistory(),
            'stages' => Bridge::openStageNames(),
            'overrides' => Settings::overrides(),
            'pool_enabled' => Settings::poolEnabled(),
            'digest_enabled' => Settings::digestEnabled(),
            'weekly_enabled' => Settings::weeklyEnabled(),
            'default_days' => Settings::defaultDays(),
            'quiet_start' => Settings::quietStart(),
            'quiet_end' => Settings::quietEnd(),
            'quiet_tz' => Settings::quietTimezone(),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'last_run' => Digest::lastRun('scheduled'),
            'last_test' => Digest::lastRun('test'),
            'digest_time' => (string) config('filealerts.digest_time', '07:30'),
            'instance_tz' => (string) config('app.timezone'),
            'mailboxes' => Settings::sendingMailboxes(),
            'sending_mailbox' => Settings::sendingMailbox(),
            'daily_cap' => Settings::dailyCap(),
        ]);
    }

    public function save(Request $request)
    {
        $this->requireAdmin();
        $input = [];
        foreach (['pool_enabled', 'digest_enabled', 'weekly_enabled', 'default_days', 'quiet_start', 'quiet_end', 'quiet_tz', 'mailbox_id', 'daily_cap'] as $key) {
            $input[$key] = $this->str($request, $key, '');
        }
        if ($request->input('daily_cap') === null) {
            // Not on the form when no mailbox can send: keep the current limit.
            $input['daily_cap'] = (string) Settings::dailyCap();
        }
        $thresholds = $request->input('thresholds', []);
        if ($thresholds === null || $thresholds === '') {
            $thresholds = [];
        }
        if (!is_array($thresholds)) {
            abort(422, 'Invalid thresholds');
        }
        foreach ($thresholds as $k => $v) {
            if ($v !== null && !is_string($v) && !is_int($v)) {
                abort(422, 'Invalid thresholds');
            }
        }
        $input['thresholds'] = $thresholds;

        $errors = Settings::save($input);
        if ($errors) {
            return redirect()->route('filealerts.settings')->withInput()->with('flash_error_unescaped', implode('<br>', array_map([self::class, 'flashSafe'], $errors)));
        }
        return redirect()->route('filealerts.settings')->with('flash_success_unescaped', self::flashSafe(__('Alert settings saved.')));
    }

    public function test(Request $request)
    {
        $admin = $this->requireAdmin();
        if (!Bridge::ready()) {
            return redirect()->route('filealerts.settings')->with('flash_error_unescaped', self::flashSafe(__('Client files is not installed, so there is nothing to send.')));
        }
        $stats = Digest::runTest($admin);
        if (!empty($stats['no_mailbox'])) {
            return redirect()->route('filealerts.settings')->with('flash_error_unescaped', self::flashSafe(
                __('No mailbox has outgoing email set up, so the test could not be emailed. Your bell shows it if you have files on your list.')
            ));
        }
        return redirect()->route('filealerts.settings')->with('flash_success_unescaped', self::flashSafe(
            \Modules\FileAlerts\Services\Text::t('A test digest is on its way to :email. It can take a minute to arrive.', ['email' => $admin->email])
        ));
    }

    protected function requireAdmin()
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            abort(403);
        }
        return $user;
    }

    /** A string parameter; absent gives $default, an array or object gives 422. */
    protected function str(Request $request, $key, $default = '')
    {
        $v = $request->input($key);
        if ($v === null) {
            return $default;
        }
        if (is_int($v) || is_float($v) || is_bool($v)) {
            return (string) $v;
        }
        if (!is_string($v)) {
            abort(422, 'Invalid ' . $key);
        }
        return $v;
    }

    /** Text safe for a flash message: escaped, and [text](url) can never turn into a link. */
    public static function flashSafe($text)
    {
        return str_replace(['[', ']', '(', ')'], ['&#91;', '&#93;', '&#40;', '&#41;'], e((string) $text));
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Http\Controllers;

use App\Mailbox;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ClosureReply\Services\Clock;
use Modules\ClosureReply\Services\ClosedNotices;
use Modules\ClosureReply\Services\Schedule;
use Modules\ClosureReply\Services\Settings;
use Modules\ClosureReply\Services\Template;

class ClosureReplyController extends Controller
{
    const TRANSITIONS = 10;

    public function settings($id)
    {
        $this->adminOnly();
        $mailbox = Mailbox::findOrFail($id);

        $errors = [];
        $bag = session('errors');
        if (is_object($bag) && $bag->has('closurereply')) {
            $errors = $bag->get('closurereply');
        }
        $old = session()->getOldInput();
        $config = Settings::load($mailbox->id);
        $form = ($errors && $old) ? Settings::formFromInput($old) : Settings::toForm($config);

        return $this->page($mailbox, $form, $errors, $config, Clock::now(), null);
    }

    public function save(Request $request, $id)
    {
        $this->adminOnly();
        $mailbox = Mailbox::findOrFail($id);

        $errors = Settings::save($mailbox->id, $request->all());
        $redirect = redirect()->route('closurereply.settings', ['id' => $mailbox->id]);
        if ($errors) {
            return $redirect->withErrors(['closurereply' => $errors])->withInput();
        }
        ClosedNotices::reset();
        \Session::flash('flash_success_floating', __('Settings saved'));
        return $redirect;
    }

    /**
     * Render the submitted (unsaved) settings at a chosen local date and time.
     */
    public function preview(Request $request, $id)
    {
        $this->adminOnly();
        $mailbox = Mailbox::findOrFail($id);

        $form = Settings::formFromInput($request->all());
        list($errors, $config) = Settings::validate($request->all());
        $at = is_string($request->input('preview_at')) ? trim($request->input('preview_at')) : '';

        $ts = null;
        if (!$errors) {
            try {
                $tz = Schedule::timezone(Settings::timezoneName());
                $ts = self::parseLocal($at, $tz);
                if ($ts === null) {
                    $errors[] = __('Preview: enter a valid date and time.');
                }
            } catch (\InvalidArgumentException $e) {
                $errors[] = __('The time zone in Manage > Settings is not valid, so no schedule can be computed.');
            }
        }

        $preview = null;
        if (!$errors) {
            $schedule = Settings::schedule($config);
            $preview = ClosedNotices::preview($config, $schedule, $ts, $mailbox->name);
            $preview['at'] = $schedule->formatAdmin($ts);
            $preview['nothing_scheduled'] = $schedule->isEmpty();
        }

        return $this->page($mailbox, $form, $errors, $errors ? null : $config, $ts ?? Clock::now(), $preview, $at);
    }

    /** "2026-12-24T09:30" or "2026-12-24 09:30" in the given zone. */
    public static function parseLocal($value, \DateTimeZone $tz)
    {
        $value = str_replace('T', ' ', (string) $value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value, $tz);
        if (!$d) {
            return null;
        }
        $errs = \DateTimeImmutable::getLastErrors();
        if ($errs && ($errs['warning_count'] || $errs['error_count'])) {
            return null;
        }
        $year = (int) substr($value, 0, 4);
        if ($year < Settings::MIN_YEAR || $year > Settings::MAX_YEAR) {
            return null;
        }
        return $d->getTimestamp();
    }

    private function page($mailbox, array $form, array $errors, $config, $from, $preview, $preview_at = '')
    {
        $tz_valid = Settings::timezoneValid();
        $transitions = [];
        $nothing = false;
        if ($tz_valid && $config) {
            $schedule = Settings::schedule($config);
            $nothing = $schedule->isEmpty();
            foreach ($schedule->transitions($from, self::TRANSITIONS) as $t) {
                $transitions[] = [
                    'at' => $schedule->formatAdmin($t['at']),
                    'open' => $t['open'],
                    // Display only: the same moment, split for the timeline.
                    'day' => self::local($t['at'], 'D, M j, Y'),
                    'time' => self::local($t['at'], 'g:i A'),
                ];
            }
        }
        $today = $tz_valid ? self::local(Clock::now(), 'Y-m-d') : null;
        if ($preview_at === '' && $tz_valid) {
            $preview_at = (new \DateTimeImmutable('@' . Clock::now()))->setTimezone(new \DateTimeZone(Settings::timezoneName()))->format('Y-m-d\TH:i');
        }

        return view('closurereply::settings', [
            'mailbox' => $mailbox,
            'form' => $form,
            'cr_errors' => $errors,
            'preview' => $preview,
            'preview_at' => $preview_at,
            'transitions' => $transitions,
            'nothing_scheduled' => $nothing,
            'timezone' => Settings::timezoneName(),
            'timezone_valid' => $tz_valid,
            'core_auto_reply' => (bool) $mailbox->auto_reply_enabled,
            'variables' => Template::VARIABLES,
            'max_subject' => Template::MAX_SUBJECT,
            'max_body' => Template::MAX_BODY,
            'max_label' => Settings::MAX_LABEL,
            'days' => Settings::DAYS,
            'today' => $today,
        ]);
    }

    /** A timestamp in the instance time zone, for display. */
    private static function local($ts, $format)
    {
        return (new \DateTimeImmutable('@' . $ts))->setTimezone(new \DateTimeZone(Settings::timezoneName()))->format($format);
    }

    protected function adminOnly()
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            abort(403);
        }
    }
}

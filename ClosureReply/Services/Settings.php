<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Services;

use Modules\ClosureReply\Entities\ClosurePeriod;
use Modules\ClosureReply\Entities\Setting;

/**
 * Validation, storage and loading of a mailbox's closures, hours and template.
 */
class Settings
{
    const MAX_CLOSURES = 100;
    const MAX_LABEL = 100;
    const MAX_CLOSURE_DAYS = 366;
    const MIN_YEAR = 2000;
    const MAX_YEAR = 2100;

    const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /** The instance time zone from core's settings (Manage > Settings). */
    public static function timezoneName()
    {
        return (string) config('app.timezone');
    }

    public static function timezoneValid()
    {
        try {
            Schedule::timezone(self::timezoneName());
            return true;
        } catch (\InvalidArgumentException $e) {
            return false;
        }
    }

    public static function closures($mailbox_id)
    {
        return ClosurePeriod::where('mailbox_id', $mailbox_id)->orderBy('start_date')->orderBy('id')->get()
            ->map(function ($c) {
                return [
                    'start' => substr((string) $c->start_date, 0, 10),
                    'end' => substr((string) $c->end_date, 0, 10),
                    'label' => (string) $c->label,
                ];
            })->all();
    }

    /**
     * The stored configuration in the normalised shape validate() returns.
     */
    public static function load($mailbox_id)
    {
        $s = Setting::find($mailbox_id);
        $hours = [];
        $stored = $s ? $s->hoursArray() : [];
        for ($d = 1; $d <= 7; $d++) {
            if ($s) {
                $h = $stored[$d] ?? ($stored[(string) $d] ?? null);
                $hours[$d] = (is_array($h) && count($h) === 2) ? [(string) $h[0], (string) $h[1]] : null;
            } else {
                $hours[$d] = $d <= 5 ? ['10:00', '16:00'] : null;
            }
        }
        return [
            'enabled' => $s ? (bool) $s->enabled : false,
            'closures' => self::closures($mailbox_id),
            'hours_enabled' => $s ? (bool) $s->hours_enabled : false,
            'hours' => $hours,
            'subject' => $s ? (string) $s->subject : Template::DEFAULT_SUBJECT,
            'body' => $s ? (string) $s->body : Template::DEFAULT_BODY,
        ];
    }

    /**
     * Turn a normalised configuration back into form input (what the settings
     * form posts), so the page can show either stored or submitted values.
     */
    public static function toForm(array $config)
    {
        $hours = [];
        for ($d = 1; $d <= 7; $d++) {
            $h = $config['hours'][$d] ?? null;
            $hours[$d] = ['open' => $h ? '1' : '', 'from' => $h ? $h[0] : '10:00', 'to' => $h ? $h[1] : '16:00'];
        }
        return [
            'enabled' => $config['enabled'] ? '1' : '',
            'closures' => array_values($config['closures']),
            'hours_enabled' => $config['hours_enabled'] ? '1' : '',
            'hours' => $hours,
            'subject' => $config['subject'],
            'body' => $config['body'],
        ];
    }

    /** Form input as posted, made safe to hand back to the form. */
    public static function formFromInput(array $input)
    {
        $closures = [];
        foreach ((array) ($input['closures'] ?? []) as $c) {
            if (is_array($c)) {
                if (trim(self::str($c['start'] ?? '') . self::str($c['end'] ?? '') . self::str($c['label'] ?? '')) === '') {
                    // The form always carries a blank row; it means nothing.
                    continue;
                }
                $closures[] = [
                    'start' => self::str($c['start'] ?? ''),
                    'end' => self::str($c['end'] ?? ''),
                    'label' => self::str($c['label'] ?? ''),
                ];
            }
        }
        $hours = [];
        $in = (array) ($input['hours'] ?? []);
        for ($d = 1; $d <= 7; $d++) {
            $h = isset($in[$d]) && is_array($in[$d]) ? $in[$d] : [];
            $hours[$d] = ['open' => !empty($h['open']) ? '1' : '', 'from' => self::str($h['from'] ?? ''), 'to' => self::str($h['to'] ?? '')];
        }
        return [
            'enabled' => !empty($input['enabled']) ? '1' : '',
            'closures' => $closures,
            'hours_enabled' => !empty($input['hours_enabled']) ? '1' : '',
            'hours' => $hours,
            'subject' => self::str($input['subject'] ?? ''),
            'body' => self::str($input['body'] ?? ''),
        ];
    }

    private static function str($v)
    {
        return is_scalar($v) ? (string) $v : '';
    }

    /**
     * Validate form input.
     *
     * @return array [list of error strings, normalised config or null]
     */
    public static function validate(array $input)
    {
        $form = self::formFromInput($input);
        $errors = [];

        // Closures. Fully blank rows are ignored (the form always has one).
        $closures = [];
        $n = 0;
        foreach ($form['closures'] as $c) {
            $start = trim($c['start']);
            $end = trim($c['end']);
            $label = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $c['label']) ?? '');
            if ($start === '' && $end === '' && $label === '') {
                continue;
            }
            $n++;
            $p = __('Closure :n', ['n' => $n]) . ': ';
            $s = Schedule::parseDate($start);
            $e = Schedule::parseDate($end);
            if (!$s) {
                $errors[] = $p . __('the start date is missing or not a valid date (YYYY-MM-DD).');
            }
            if (!$e) {
                $errors[] = $p . __('the end date is missing or not a valid date (YYYY-MM-DD).');
            }
            if ($s && $e) {
                if ($e < $s) {
                    $errors[] = $p . __('the end date is before the start date.');
                } else {
                    $ys = (int) substr($s, 0, 4);
                    $ye = (int) substr($e, 0, 4);
                    if ($ys < self::MIN_YEAR || $ye > self::MAX_YEAR) {
                        $errors[] = $p . __('dates must be between :min and :max.', ['min' => self::MIN_YEAR, 'max' => self::MAX_YEAR]);
                    } else {
                        $days = (new \DateTimeImmutable($s))->diff(new \DateTimeImmutable($e))->days + 1;
                        if ($days > self::MAX_CLOSURE_DAYS) {
                            $errors[] = $p . __('a closure can be at most :max days long.', ['max' => self::MAX_CLOSURE_DAYS]);
                        }
                    }
                }
            }
            if (mb_strlen($label) > self::MAX_LABEL) {
                $errors[] = $p . __('the label is longer than :max characters.', ['max' => self::MAX_LABEL]);
            }
            $closures[] = ['start' => $s ?: $start, 'end' => $e ?: $end, 'label' => $label];
        }
        if (count($closures) > self::MAX_CLOSURES) {
            $errors[] = __('At most :max closures per mailbox.', ['max' => self::MAX_CLOSURES]);
        }

        // Weekly hours.
        $hours_enabled = $form['hours_enabled'] === '1';
        $hours = [];
        $any_open = false;
        foreach (self::DAYS as $d => $day_name) {
            $h = $form['hours'][$d];
            $hours[$d] = null;
            if ($h['open'] !== '1') {
                continue;
            }
            $from = Schedule::parseTime(trim($h['from']));
            $to = Schedule::parseTime(trim($h['to']));
            $ok = true;
            if ($from === null || $to === null) {
                $ok = false;
                if ($hours_enabled) {
                    $errors[] = __($day_name) . ': ' . __('opening and closing times must be valid times (HH:MM).');
                }
            } elseif ($from >= $to) {
                $ok = false;
                if ($hours_enabled) {
                    $errors[] = __($day_name) . ': ' . __('the closing time must be after the opening time. Hours cannot cross midnight.');
                }
            }
            if ($ok) {
                $hours[$d] = [trim($h['from']), trim($h['to'])];
                $any_open = true;
            }
        }
        if ($hours_enabled && !$any_open && !$errors) {
            $errors[] = __('Office hours are on but every day is closed. Open at least one day or turn office hours off.');
        }

        // Template.
        $enabled = $form['enabled'] === '1';
        $subject = trim(preg_replace('/[\r\n\t]+/', ' ', $form['subject']));
        $raw_body = $form['body'];
        if (mb_strlen($subject) > Template::MAX_SUBJECT) {
            $errors[] = __('The subject is longer than :max characters.', ['max' => Template::MAX_SUBJECT]);
        }
        if (mb_strlen($raw_body) > Template::MAX_BODY) {
            $errors[] = __('The message is longer than :max characters.', ['max' => Template::MAX_BODY]);
        }
        $allowed = '{' . implode('}, {', Template::VARIABLES) . '}';
        foreach (['subject' => $subject, 'message' => $raw_body] as $field => $text) {
            foreach (Template::unknownVariables($text) as $bad) {
                $errors[] = __('Unknown variable {:name} in the :field. Allowed variables: :allowed.', [
                    'name' => mb_substr($bad, 0, 40), 'field' => __($field), 'allowed' => $allowed,
                ]);
            }
        }
        $body = mb_strlen($raw_body) > Template::MAX_BODY ? '' : Template::sanitizeBody($raw_body);
        if ($enabled) {
            if ($subject === '') {
                $errors[] = __('A subject is required when the closed notice is on.');
            }
            if (trim(strip_tags($body)) === '') {
                $errors[] = __('A message is required when the closed notice is on.');
            }
        }
        if (mb_strlen($body) > Template::MAX_BODY * 2) {
            $errors[] = __('The message is too long.');
        }

        if ($errors) {
            return [$errors, null];
        }

        return [[], [
            'enabled' => $enabled,
            'closures' => $closures,
            'hours_enabled' => $hours_enabled,
            'hours' => $hours,
            'subject' => $subject,
            'body' => $body,
        ]];
    }

    /** @return array error strings; empty on success */
    public static function save($mailbox_id, array $input)
    {
        list($errors, $config) = self::validate($input);
        if ($errors) {
            return $errors;
        }
        \DB::transaction(function () use ($mailbox_id, $config) {
            $s = Setting::find($mailbox_id) ?: new Setting(['mailbox_id' => $mailbox_id]);
            $s->mailbox_id = $mailbox_id;
            $s->enabled = $config['enabled'];
            $s->hours_enabled = $config['hours_enabled'];
            $s->hours = json_encode($config['hours']);
            $s->subject = $config['subject'];
            $s->body = $config['body'];
            $s->save();

            ClosurePeriod::where('mailbox_id', $mailbox_id)->delete();
            foreach ($config['closures'] as $c) {
                ClosurePeriod::create([
                    'mailbox_id' => $mailbox_id,
                    'start_date' => $c['start'],
                    'end_date' => $c['end'],
                    'label' => $c['label'] !== '' ? $c['label'] : null,
                ]);
            }
        });
        return [];
    }

    /**
     * The schedule for a configuration, in the instance time zone.
     *
     * @throws \InvalidArgumentException on an invalid time zone
     */
    public static function schedule(array $config, $timezone = null)
    {
        $hours = null;
        if ($config['hours_enabled']) {
            $hours = [];
            for ($d = 1; $d <= 7; $d++) {
                $hours[$d] = $config['hours'][$d] ?? null;
            }
        }
        return new Schedule($timezone ?? self::timezoneName(), $config['closures'], $hours);
    }

    /**
     * What the module works with for one mailbox, or null when it should do
     * nothing at all: not configured, switched off, nothing scheduled, or the
     * time zone is invalid.
     *
     * @return array|null ['config' => array, 'schedule' => Schedule]
     */
    public static function active($mailbox_id)
    {
        $s = Setting::find($mailbox_id);
        if (!$s || !$s->enabled || trim((string) $s->subject) === '' || trim(strip_tags((string) $s->body)) === '') {
            return null;
        }
        $config = self::load($mailbox_id);
        try {
            $schedule = self::schedule($config);
        } catch (\InvalidArgumentException $e) {
            \Log::warning('ClosureReply: not sending closed notices for mailbox ' . (int) $mailbox_id . ': ' . $e->getMessage());
            return null;
        }
        if ($schedule->isEmpty()) {
            return null;
        }
        return ['config' => $config, 'schedule' => $schedule];
    }

    public static function onMailboxDeleted($mailbox_id)
    {
        ClosurePeriod::where('mailbox_id', $mailbox_id)->delete();
        \Modules\ClosureReply\Entities\Notice::where('mailbox_id', $mailbox_id)->delete();
        Setting::where('mailbox_id', $mailbox_id)->delete();
    }
}

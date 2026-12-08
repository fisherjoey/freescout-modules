<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Services;

/**
 * Admin settings, stored in core's options table under "filealerts.*", and
 * the per-stage thresholds in fa_stage_thresholds. Reads skip core's option
 * cache so a long-running queue worker always sees the saved values.
 */
class Settings
{
    const DEFAULT_DAYS = 5;
    const MAX_DAYS = 365;
    const DEFAULT_QUIET_START = '20:00';
    const DEFAULT_QUIET_END = '07:00';
    const DEFAULT_TZ = 'America/Edmonton';
    const DEFAULT_DAILY_CAP = 100;
    const MAX_DAILY_CAP = 10000;

    private static function get($key, $default)
    {
        $v = \Option::get('filealerts.' . $key, null, false, false);
        return ($v === null || $v === false || $v === '') ? $default : $v;
    }

    private static function set($key, $value)
    {
        \Option::set('filealerts.' . $key, (string) $value);
    }

    public static function poolEnabled()
    {
        return (string) self::get('pool_enabled', '1') === '1';
    }

    public static function digestEnabled()
    {
        return (string) self::get('digest_enabled', '1') === '1';
    }

    public static function weeklyEnabled()
    {
        return (string) self::get('weekly_enabled', '1') === '1';
    }

    public static function defaultDays()
    {
        $d = (int) self::get('default_days', self::DEFAULT_DAYS);
        return ($d >= 1 && $d <= self::MAX_DAYS) ? $d : self::DEFAULT_DAYS;
    }

    public static function quietStart()
    {
        $v = (string) self::get('quiet_start', self::DEFAULT_QUIET_START);
        return self::validTime($v) ? $v : self::DEFAULT_QUIET_START;
    }

    public static function quietEnd()
    {
        $v = (string) self::get('quiet_end', self::DEFAULT_QUIET_END);
        return self::validTime($v) ? $v : self::DEFAULT_QUIET_END;
    }

    public static function quietTimezone()
    {
        $v = (string) self::get('quiet_tz', self::DEFAULT_TZ);
        return in_array($v, \DateTimeZone::listIdentifiers(), true) ? $v : self::DEFAULT_TZ;
    }

    /** Alert emails one mailbox may send per day before the rest wait for the next day. */
    public static function dailyCap()
    {
        $n = (int) self::get('daily_cap', self::DEFAULT_DAILY_CAP);
        return ($n >= 1 && $n <= self::MAX_DAILY_CAP) ? $n : self::DEFAULT_DAILY_CAP;
    }

    /** The mailbox picked on the admin page (0 = not picked: use the default). */
    public static function chosenMailboxId()
    {
        return (int) self::get('mailbox_id', 0);
    }

    /** Whether a mailbox has its own outgoing email set up (an outgoing server). */
    public static function canSend($mailbox)
    {
        return $mailbox && trim((string) $mailbox->out_server) !== '';
    }

    /** Mailboxes with outgoing email set up, by id: the choices on the admin page. */
    public static function sendingMailboxes()
    {
        return \App\Mailbox::whereNotNull('out_server')->where('out_server', '!=', '')->orderBy('id')->get();
    }

    /**
     * The mailbox every alert email goes through: the one picked on the admin
     * page if it can still send, otherwise the first mailbox that can. Null
     * when no mailbox has outgoing email set up. FreeScout's system mail
     * settings are never used.
     */
    public static function sendingMailbox()
    {
        $id = self::chosenMailboxId();
        if ($id) {
            $mb = \App\Mailbox::find($id);
            if (self::canSend($mb)) {
                return $mb;
            }
        }
        return self::sendingMailboxes()->first();
    }

    public static function validTime($v)
    {
        return is_string($v) && (bool) preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $v);
    }

    /** Per-stage overrides: [stage_id => days], 0 = never flag that stage. */
    public static function overrides()
    {
        if (!Bridge::has('fa_stage_thresholds')) {
            return [];
        }
        return \DB::table('fa_stage_thresholds')->pluck('days', 'stage_id')->map(function ($d) {
            return (int) $d;
        })->all();
    }

    /** Days after which a file in this stage counts as stuck; 0 = never. */
    public static function thresholdFor($stage_id, ?array $overrides = null, $default = null)
    {
        $overrides = $overrides ?? self::overrides();
        if (array_key_exists((int) $stage_id, $overrides)) {
            return (int) $overrides[(int) $stage_id];
        }
        return $default ?? self::defaultDays();
    }

    /**
     * Check and save the admin form. $input holds plain strings (the
     * controller rejects arrays where a string belongs). Returns a list of
     * error messages; nothing is saved when there are any.
     */
    public static function save(array $input)
    {
        $errors = [];
        $days = trim((string) ($input['default_days'] ?? ''));
        if (!ctype_digit($days) || (int) $days < 1 || (int) $days > self::MAX_DAYS) {
            $errors[] = __('Days before a file counts as stuck must be a whole number from 1 to :max.', ['max' => self::MAX_DAYS]);
        }
        $start = trim((string) ($input['quiet_start'] ?? ''));
        $end = trim((string) ($input['quiet_end'] ?? ''));
        if (!self::validTime($start) || !self::validTime($end)) {
            $errors[] = __('Enter quiet hours as a time such as 20:00.');
        }
        $tz = trim((string) ($input['quiet_tz'] ?? ''));
        if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            $errors[] = __('Pick a time zone from the list.');
        }
        $cap = trim((string) ($input['daily_cap'] ?? (string) self::DEFAULT_DAILY_CAP));
        if (!ctype_digit($cap) || (int) $cap < 1 || (int) $cap > self::MAX_DAILY_CAP) {
            $errors[] = __('The daily limit must be a whole number from 1 to :max.', ['max' => self::MAX_DAILY_CAP]);
        }
        $mailbox_id = trim((string) ($input['mailbox_id'] ?? ''));
        if ($mailbox_id !== '' && (!ctype_digit($mailbox_id) || !self::canSend(\App\Mailbox::find((int) $mailbox_id)))) {
            $errors[] = __('Pick a mailbox that has outgoing email set up.');
        }
        $overrides = [];
        $stages = Bridge::openStageNames();
        foreach ((array) ($input['thresholds'] ?? []) as $stage_id => $value) {
            $value = trim((string) $value);
            if (!ctype_digit((string) $stage_id) || !isset($stages[(int) $stage_id])) {
                continue;
            }
            if ($value === '') {
                continue;
            }
            if (!ctype_digit($value) || (int) $value > self::MAX_DAYS) {
                $errors[] = __('The limit for :stage must be empty, 0, or a whole number up to :max.', ['stage' => $stages[(int) $stage_id], 'max' => self::MAX_DAYS]);
                continue;
            }
            $overrides[(int) $stage_id] = (int) $value;
        }
        if ($errors) {
            return $errors;
        }

        self::set('pool_enabled', !empty($input['pool_enabled']) ? '1' : '0');
        self::set('digest_enabled', !empty($input['digest_enabled']) ? '1' : '0');
        self::set('weekly_enabled', !empty($input['weekly_enabled']) ? '1' : '0');
        self::set('default_days', (int) $days);
        self::set('quiet_start', $start);
        self::set('quiet_end', $end);
        self::set('quiet_tz', $tz);
        self::set('daily_cap', (int) $cap);
        self::set('mailbox_id', $mailbox_id === '' ? '0' : (string) (int) $mailbox_id);
        if (Bridge::has('fa_stage_thresholds')) {
            \DB::table('fa_stage_thresholds')->delete();
            foreach ($overrides as $stage_id => $d) {
                \DB::table('fa_stage_thresholds')->insert(['stage_id' => $stage_id, 'days' => $d]);
            }
        }
        return [];
    }
}

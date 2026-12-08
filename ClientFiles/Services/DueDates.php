<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Services;

use Carbon\Carbon;
use Modules\ClientFiles\Entities\ClientFile;

/**
 * Due dates: the clock, checking a date someone typed, the default for new
 * files, and how close a file is to its due date.
 */
class DueDates
{
    const NONE = 'none';
    const OK = 'ok';
    const SOON = 'soon';
    const LATE = 'late';

    /** Days before the due date that count as "due soon" (the due day itself included). */
    const SOON_DAYS = 14;

    /** How far back and ahead a due date may be, in years. */
    const RANGE_YEARS = 3;

    /** Option holding the default for new files: '' for none, or 'MM-DD'. */
    const OPTION_DEFAULT = 'clientfiles.default_due';

    /** Test hook: a Carbon (or date string) used as "now" instead of the real time. */
    public static $now = null;

    public static function now()
    {
        if (self::$now !== null) {
            return self::$now instanceof Carbon ? self::$now->copy() : Carbon::parse(self::$now);
        }
        return Carbon::now();
    }

    public static function today()
    {
        return self::now()->startOfDay();
    }

    /**
     * A date typed by someone: 'YYYY-MM-DD', a real calendar date, within
     * RANGE_YEARS back or ahead of today. Returns a Carbon at midnight, or
     * throws InvalidArgumentException with a plain message.
     */
    public static function parse($value)
    {
        $value = trim((string) $value);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new \InvalidArgumentException(__('Enter the due date as a real date, for example :example.', ['example' => self::today()->format('Y') . '-04-30']));
        }
        $date = Carbon::createFromDate((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
        $today = self::today();
        if ($date->lt($today->copy()->subYears(self::RANGE_YEARS)) || $date->gt($today->copy()->addYears(self::RANGE_YEARS))) {
            throw new \InvalidArgumentException(__('Pick a due date within :n years of today.', ['n' => self::RANGE_YEARS]));
        }
        return $date;
    }

    // Default for new files

    /** The stored default: null for none, or [month, day]. */
    public static function defaultRule()
    {
        $v = (string) \Option::get(self::OPTION_DEFAULT, '', true, false);
        if (!preg_match('/^(\d{2})-(\d{2})$/', $v, $m) || !self::validMonthDay((int) $m[1], (int) $m[2])) {
            return null;
        }
        return [(int) $m[1], (int) $m[2]];
    }

    /** Store the default: null (none) or a month and day. Returns false when the day is not valid. */
    public static function setDefaultRule($month, $day)
    {
        if ($month === null) {
            \Option::set(self::OPTION_DEFAULT, '');
            return true;
        }
        if (!self::validMonthDay((int) $month, (int) $day)) {
            return false;
        }
        \Option::set(self::OPTION_DEFAULT, sprintf('%02d-%02d', $month, $day));
        return true;
    }

    /**
     * A month and day that exist every year. February 29 is refused, because
     * it would be missing three years out of four.
     */
    public static function validMonthDay($month, $day)
    {
        return $month >= 1 && $month <= 12 && $day >= 1 && checkdate($month, $day, 2023);
    }

    /**
     * The due date a file opened today gets: the rule's month and day this
     * year, or next year when that day has passed. Null when there is no rule.
     */
    public static function defaultDate()
    {
        $rule = self::defaultRule();
        if (!$rule) {
            return null;
        }
        $today = self::today();
        $date = Carbon::createFromDate($today->year, $rule[0], $rule[1])->startOfDay();
        if ($date->lt($today)) {
            $date = Carbon::createFromDate($today->year + 1, $rule[0], $rule[1])->startOfDay();
        }
        return $date;
    }

    // State

    /** The file's due date as a Carbon at midnight, or null. */
    public static function dateOf(ClientFile $file)
    {
        $v = $file->getAttributes()['due_date'] ?? null;
        if (!$v) {
            return null;
        }
        return Carbon::parse(substr((string) $v, 0, 10))->startOfDay();
    }

    /**
     * 'none' without a due date; 'late' when past due and the file is still
     * open; 'soon' when due within SOON_DAYS days (today counts); 'ok'
     * otherwise. A completed file is never soon or late.
     */
    public static function state(ClientFile $file)
    {
        $due = self::dateOf($file);
        if (!$due) {
            return self::NONE;
        }
        if (self::isCompleted($file)) {
            return self::OK;
        }
        $today = self::today();
        if ($due->lt($today)) {
            return self::LATE;
        }
        if ($due->lte($today->copy()->addDays(self::SOON_DAYS))) {
            return self::SOON;
        }
        return self::OK;
    }

    /** Whole days from today to the due date (negative when past). */
    public static function daysLeft(ClientFile $file)
    {
        $due = self::dateOf($file);
        return $due ? (int) self::today()->diffInDays($due, false) : null;
    }

    protected static function isCompleted(ClientFile $file)
    {
        if ($file->closed_at) {
            return true;
        }
        $stage = $file->relationLoaded('stage') ? $file->stage : \Modules\ClientFiles\Entities\Stage::find($file->stage_id);
        return $stage && $stage->is_final;
    }

    /**
     * Short text for the state, so it never depends on colour alone:
     * "No due date", "On track", "Due today", "Due in 5 days", "Late by 3 days".
     */
    public static function label(ClientFile $file)
    {
        $state = self::state($file);
        if ($state === self::NONE) {
            return __('No due date');
        }
        $days = self::daysLeft($file);
        if ($state === self::LATE) {
            $n = -$days;
            return $n == 1 ? __('Late by 1 day') : __('Late by :n days', ['n' => $n]);
        }
        if ($state === self::SOON) {
            if ($days == 0) {
                return __('Due today');
            }
            return $days == 1 ? __('Due tomorrow') : __('Due in :n days', ['n' => $days]);
        }
        return __('On track');
    }

    /** CSS chip class for the state. */
    public static function chipClass($state)
    {
        return [self::LATE => 'cf-chip-red', self::SOON => 'cf-chip-amber', self::OK => 'cf-chip-green'][$state] ?? 'cf-chip-neutral';
    }

    /** "Apr 30" this year, "Apr 30, 2027" in another year. */
    public static function short($date)
    {
        if (!$date) {
            return '';
        }
        return $date->year == self::today()->year ? $date->format('M j') : $date->format('M j, Y');
    }
}

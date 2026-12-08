<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * The validated filters of one report request: the date range, the mailbox
 * scope and the stuck-file threshold. Built only through fromRequest(), which
 * validates and clamps every query parameter.
 */
class Filters
{
    const PRESETS = [
        '7d' => 'Last 7 days',
        '30d' => 'Last 30 days',
        'month' => 'This month',
        'custom' => 'Custom',
    ];

    /** @var string One of the PRESETS keys. */
    public $preset = '30d';

    /** @var Carbon First day of the range, 00:00:00 in the viewer's timezone. */
    public $from;

    /** @var Carbon Last day of the range, 23:59:59 in the viewer's timezone. */
    public $to;

    /** @var string Viewer's timezone, used to cut days. */
    public $tz = 'UTC';

    /** @var int[] Mailboxes every query is limited to. Never wider than what the user can view. */
    public $mailboxIds = [];

    /** @var int|null The single mailbox picked in the selector, or null for all the user can view. */
    public $mailboxId = null;

    /** @var int[] All mailboxes the user can view (for the selector). */
    public $allowedMailboxIds = [];

    /**
     * @var int|null Set when the user has core's "User can see only assigned
     * conversations" permission: every conversation query is then limited to
     * conversations assigned to or created by this user. Null for everyone else.
     */
    public $onlyAssignedUserId = null;

    /** @var int Client files in their stage this many days or more count as stuck. */
    public $stuckDays = 5;

    /** @var int|null Stage picked for the "Peak weeks" chart (Capacity by person), or null for the default. */
    public $stageId = null;

    /** @var bool True when custom dates were given but could not be used. */
    public $invalidDates = false;

    /**
     * @param Request $request
     * @param \App\User $user
     * @param Carbon $now Current time (any timezone).
     */
    public static function fromRequest(Request $request, $user, Carbon $now)
    {
        $f = new self();
        $f->tz = self::userTimezone($user);
        $today = $now->copy()->setTimezone($f->tz)->startOfDay();

        // Every parameter may arrive as an array (preset[]=1). Anything that is
        // not a plain string falls back to its default.
        $preset = $request->input('preset', '30d');
        if (!is_string($preset) || !array_key_exists($preset, self::PRESETS)) {
            $preset = '30d';
        }

        $from = null;
        $to = null;
        if ($preset === 'custom') {
            $from = self::parseDate($request->input('from'), $f->tz);
            $to = self::parseDate($request->input('to'), $f->tz);
            if (!$from || !$to) {
                $f->invalidDates = true;
                $preset = '30d';
            }
        }
        switch ($preset) {
            case '7d':
                $from = $today->copy()->subDays(6);
                $to = $today->copy();
                break;
            case '30d':
                $from = $today->copy()->subDays(29);
                $to = $today->copy();
                break;
            case 'month':
                $from = $today->copy()->startOfMonth();
                $to = $today->copy();
                break;
        }
        if ($from->gt($to)) {
            list($from, $to) = [$to, $from];
        }
        // No future days: there is nothing to report there.
        if ($to->gt($today)) {
            $to = $today->copy();
        }
        if ($from->gt($to)) {
            $from = $to->copy();
        }
        $max = max(1, (int) config('reports.max_range_days', 366));
        if ($from->diffInDays($to) + 1 > $max) {
            $from = $to->copy()->subDays($max - 1);
        }
        $f->preset = $preset;
        $f->from = $from->startOfDay();
        $f->to = $to->copy()->endOfDay();

        // Mailbox scope: only what the user can view (core's own rule; admins see all).
        $f->allowedMailboxIds = array_values(array_map('intval', $user->mailboxesIdsCanView()));
        $f->mailboxIds = $f->allowedMailboxIds;
        $mb = self::digits($request->input('mailbox'));
        if ($mb !== null && in_array($mb, $f->allowedMailboxIds, true)) {
            $f->mailboxId = $mb;
            $f->mailboxIds = [$mb];
        }
        // Core's per-user restriction (ConversationPolicy::checkIsOnlyAssigned).
        // canSeeOnlyAssignedConversations() is false for admins and honours the
        // global "permissions for all users" setting, like core's own lists.
        if ($user->canSeeOnlyAssignedConversations()) {
            $f->onlyAssignedUserId = (int) $user->id;
        }

        $default = (int) config('reports.stuck_days', 5);
        $stuck = self::digits($request->input('stuck_days'));
        $f->stuckDays = $stuck !== null ? max(1, min(365, $stuck)) : $default;

        // Only a number here; the report checks that the stage exists.
        $stage = self::digits($request->input('stage'));
        $f->stageId = $stage !== null && $stage > 0 ? $stage : null;

        return $f;
    }

    /** Start of the range as a database timestamp string (in the app timezone). */
    public function fromDb()
    {
        return $this->from->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    /** End of the range as a database timestamp string (in the app timezone). */
    public function toDb()
    {
        return $this->to->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    /** List of Y-m-d day keys in the range, in the viewer's timezone. */
    public function days()
    {
        $out = [];
        $d = $this->from->copy();
        while ($d->lte($this->to)) {
            $out[] = $d->format('Y-m-d');
            $d->addDay();
        }
        return $out;
    }

    /** Query parameters that reproduce these filters (for links and CSV export). */
    public function query()
    {
        $q = ['preset' => $this->preset];
        if ($this->preset === 'custom') {
            $q['from'] = $this->from->format('Y-m-d');
            $q['to'] = $this->to->format('Y-m-d');
        }
        if ($this->mailboxId) {
            $q['mailbox'] = $this->mailboxId;
        }
        return $q;
    }

    /**
     * A non-negative whole number given as digits, or null. Arrays, floats,
     * booleans and anything else are rejected. Ints pass too, for callers that
     * build a Request in code; over HTTP every value is a string or an array.
     */
    protected static function digits($value)
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (is_string($value) && $value !== '' && strlen($value) <= 9 && ctype_digit($value)) {
            return (int) $value;
        }
        return null;
    }

    protected static function parseDate($value, $tz)
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000) {
            return null;
        }
        return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, $tz);
    }

    protected static function userTimezone($user)
    {
        $tz = $user && !empty($user->timezone) ? $user->timezone : config('app.timezone');
        try {
            new \DateTimeZone($tz);
        } catch (\Exception $e) {
            $tz = 'UTC';
        }
        return $tz;
    }
}

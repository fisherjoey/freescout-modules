<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Services;

use Carbon\Carbon;

/** The module's "now", in the instance timezone. Tests freeze it. */
class Clock
{
    private static $frozen = null;

    public static function now()
    {
        return self::$frozen ? self::$frozen->copy()->setTimezone(config('app.timezone')) : Carbon::now();
    }

    public static function freeze(Carbon $at)
    {
        self::$frozen = $at->copy();
    }

    /**
     * A time this module stored (written with Clock::now(), so in the
     * instance time zone) as wall-clock text in the instance time zone,
     * e.g. "Dec 7, 2026 19:31". Formatted by PHP itself: core's
     * User::dateFormat goes through ICU, whose time zone data can disagree
     * with PHP's and show the time an hour off.
     */
    public static function display($stored, $format = 'M j, Y H:i')
    {
        if (!$stored) {
            return '';
        }
        $tz = config('app.timezone');
        try {
            $at = $stored instanceof Carbon ? $stored->copy() : Carbon::createFromFormat('Y-m-d H:i:s', (string) $stored, $tz);
        } catch (\Throwable $e) {
            return '';
        }
        return $at->setTimezone($tz)->format($format);
    }

    public static function reset()
    {
        self::$frozen = null;
    }
}

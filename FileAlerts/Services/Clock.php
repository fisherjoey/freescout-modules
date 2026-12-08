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

    public static function reset()
    {
        self::$frozen = null;
    }
}

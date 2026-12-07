<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Services;

use Carbon\Carbon;

/** The module's single source of "now", so tests can pin it. */
class Clock
{
    private static $frozen;

    public static function now()
    {
        return self::$frozen ? self::$frozen->copy() : Carbon::now();
    }

    public static function freeze($at = null)
    {
        self::$frozen = $at ? Carbon::parse($at) : null;
    }
}

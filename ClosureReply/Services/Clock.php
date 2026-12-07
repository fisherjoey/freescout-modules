<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Services;

/**
 * The module's only source of "now". Tests replace it.
 */
class Clock
{
    /** @var callable|null returns a Unix timestamp */
    public static $override = null;

    public static function now()
    {
        if (self::$override) {
            return (int) call_user_func(self::$override);
        }
        return time();
    }

    /** Freeze the clock at an absolute time ("2026-12-24 17:00:00 UTC" or "@1766595600"). */
    public static function freeze($datetime)
    {
        $ts = is_int($datetime) ? $datetime : (new \DateTimeImmutable($datetime))->getTimestamp();
        self::$override = function () use ($ts) {
            return $ts;
        };
    }

    public static function reset()
    {
        self::$override = null;
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Services;

/**
 * Admin-editable settings, stored with core's Option table. Read without
 * core's in-process option cache, which Option::set does not refresh.
 */
class Settings
{
    const LOG_DAYS = 'audit.log_retention_days';
    const YEARS = 'audit.retention_years';

    public static function minLogDays()
    {
        return (int) config('audit.log_retention_min_days', 30);
    }

    /** Days to keep access log rows, never below the minimum. */
    public static function logRetentionDays()
    {
        $v = \Option::get(self::LOG_DAYS, null, true, false);
        $days = ($v === null || $v === '' || $v === false) ? (int) config('audit.log_retention_days', 400) : (int) $v;
        return max(self::minLogDays(), $days);
    }

    public static function setLogRetentionDays($days)
    {
        $days = max(self::minLogDays(), (int) $days);
        \Option::set(self::LOG_DAYS, $days);
        return $days;
    }

    /** Retention period in whole years, or null when the firm has not set one. */
    public static function retentionYears()
    {
        $v = \Option::get(self::YEARS, null, true, false);
        if ($v === null || $v === '' || $v === false || (int) $v < 1) {
            return null;
        }
        return (int) $v;
    }

    /** Null or anything below 1 turns the report off. */
    public static function setRetentionYears($years)
    {
        if ($years === null || $years === '' || (int) $years < 1) {
            \Option::remove(self::YEARS);
            return null;
        }
        $years = min(100, (int) $years);
        \Option::set(self::YEARS, $years);
        return $years;
    }
}

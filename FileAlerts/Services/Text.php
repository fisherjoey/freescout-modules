<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Services;

/**
 * Translated text with placeholders filled in one pass, so a client name that
 * happens to contain ":stage" is never filled in a second time. The result is
 * plain text: escape it on output.
 */
class Text
{
    public static function t($key, array $replace = [])
    {
        $pairs = [];
        foreach ($replace as $k => $v) {
            $pairs[':' . $k] = (string) $v;
        }
        return strtr(__($key), $pairs);
    }
}

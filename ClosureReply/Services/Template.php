<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Services;

/**
 * The closed notice template: a plain-text subject and an HTML body with a
 * fixed set of {variables}.
 */
class Template
{
    const VARIABLES = ['reopen_date', 'closure_label', 'customer_first_name', 'mailbox_name'];

    const MAX_SUBJECT = 128;
    const MAX_BODY = 10000;

    const DEFAULT_SUBJECT = 'We are closed until {reopen_date}';
    const DEFAULT_BODY = '<p>Hello {customer_first_name},</p>'
        . '<p>Thank you for your message. Our office is closed and reopens on {reopen_date}. We will reply after we reopen.</p>'
        . '<p>{mailbox_name}</p>';

    /** Names inside {...} that are not allowed, in order of appearance. */
    public static function unknownVariables($text)
    {
        preg_match_all('/\{([^{}]*)\}/', (string) $text, $m);
        $bad = [];
        foreach ($m[1] as $name) {
            if (!in_array($name, self::VARIABLES, true) && !in_array($name, $bad, true)) {
                $bad[] = $name;
            }
        }
        return $bad;
    }

    /**
     * Core's sanitiser, as core applies it to its own auto-reply message.
     */
    public static function sanitizeBody($html)
    {
        $html = \Helper::purifyHtml((string) $html);
        return trim(\Helper::stripDangerousTags($html));
    }

    /** Values substituted into a plain-text subject. */
    public static function renderSubject($subject, array $values)
    {
        $map = [];
        foreach (self::VARIABLES as $v) {
            $val = (string) ($values[$v] ?? '');
            $val = preg_replace('/[\r\n\t]+/', ' ', $val);
            // Core runs its own {%var%} replacement over the text afterwards.
            $val = str_replace('{%', '{ %', $val);
            $map['{' . $v . '}'] = $val;
        }
        $out = strtr((string) $subject, $map);
        return trim(preg_replace('/[\r\n]+/', ' ', $out));
    }

    /** Values are HTML-escaped; the template itself was sanitised on save and is sanitised again here. */
    public static function renderBody($body, array $values)
    {
        $map = [];
        foreach (self::VARIABLES as $v) {
            $val = e((string) ($values[$v] ?? ''));
            $map['{' . $v . '}'] = str_replace('{%', '{ %', $val);
        }
        return self::sanitizeBody(strtr((string) $body, $map));
    }
}

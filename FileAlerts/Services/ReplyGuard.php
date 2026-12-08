<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Services;

/**
 * Keeps replies to alert emails out of the helpdesk.
 *
 * Alert emails go out from a customer-facing mailbox. Core imports any email
 * to that mailbox whose In-Reply-To or References it does not recognise as a
 * new customer conversation, and it only recognises staff replies through its
 * own signed notification Message-IDs, which would post the reply into a
 * client's conversation. So alert emails carry a Message-ID of their own,
 * signed with the app key (filealerts-USER-RANDOM-HASH@domain), the same token
 * as a "Reference" line in the body, Reply-To set to the reader's own address,
 * and Auto-Submitted / X-Auto-Response-Suppress headers. If a reply still
 * reaches the mailbox, core's fetch_emails.should_save_thread filter sees the
 * signed token in its In-Reply-To, References or quoted body and core skips
 * the message, as it does for any message that filter refuses.
 */
class ReplyGuard
{
    const PREFIX = 'filealerts';

    public static function token($user_id)
    {
        $rand = bin2hex(random_bytes(4));
        return self::PREFIX . '-' . (int) $user_id . '-' . $rand . '-' . self::hash((int) $user_id, $rand);
    }

    private static function hash($user_id, $rand)
    {
        return substr(hash_hmac('sha256', 'filealerts|' . $user_id . '|' . $rand, (string) config('app.key')), 0, 16);
    }

    /** Whether a Message-ID or token was made by this module (the signature is checked). */
    public static function isOurs($id)
    {
        if (!is_string($id) || !preg_match('/' . self::PREFIX . '-(\d{1,10})-([0-9a-f]{8})-([0-9a-f]{16})/', $id, $m)) {
            return false;
        }
        return hash_equals(self::hash((int) $m[1], $m[2]), $m[3]);
    }

    /** Every signed token found in a piece of text. */
    public static function found($text)
    {
        if (!is_string($text) || stripos($text, self::PREFIX . '-') === false) {
            return false;
        }
        preg_match_all('/' . self::PREFIX . '-\d{1,10}-[0-9a-f]{8}-[0-9a-f]{16}/', $text, $m);
        foreach ($m[0] as $token) {
            if (self::isOurs($token)) {
                return true;
            }
        }
        return false;
    }

    /** fetch_emails.should_save_thread: false for a reply to an alert email. */
    public static function shouldSave($save, $data)
    {
        if ($save === false || !is_array($data)) {
            return $save;
        }
        $texts = [];
        $message = $data['message'] ?? null;
        if (is_object($message)) {
            foreach (['getInReplyTo', 'getReferences', 'getHeader'] as $method) {
                if (method_exists($message, $method)) {
                    try {
                        $v = $message->$method();
                        $texts[] = is_scalar($v) || (is_object($v) && method_exists($v, '__toString')) ? (string) $v
                            : (is_array($v) ? implode(' ', array_map('strval', $v)) : (is_object($v) && isset($v->raw) ? (string) $v->raw : ''));
                    } catch (\Throwable $e) {
                        // Unreadable header: look at the rest.
                    }
                }
            }
        }
        $texts[] = (string) ($data['body'] ?? '');
        foreach ($texts as $text) {
            if (self::found($text)) {
                \Log::info('[FileAlerts] Skipped a reply to an alert email (' . ($data['message_id'] ?? '') . ').');
                return false;
            }
        }
        return $save;
    }
}

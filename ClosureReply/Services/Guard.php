<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Services;

/**
 * Who must never get a closed notice. Stricter than core's own auto-reply
 * checks, which it includes.
 */
class Guard
{
    /** Local parts that never read their mail. "+tag" and "-suffix" variants match too. */
    const NO_REPLY_PATTERN = '/^(no[-_.]?reply|do[-_.]?not[-_.]?reply|mailer[-_.]?daemon|postmaster|bounces?)([+\-_.].*)?$/i';

    const PRECEDENCE_SUPPRESS = ['bulk', 'junk', 'list', 'auto_reply'];

    /**
     * Why no notice may be sent, or null when it may.
     *
     * @param \App\Conversation $conversation
     * @param \App\Thread|null  $thread the customer's first message
     */
    public static function reason($conversation, $thread)
    {
        if (!empty($conversation->imported)) {
            return 'imported';
        }
        if (method_exists($conversation, 'isSpam') && $conversation->isSpam()) {
            return 'spam';
        }
        $email = self::normaliseEmail($conversation->customer_email);
        if ($email === '') {
            return 'no_email';
        }
        if (!$thread) {
            return 'no_thread';
        }
        if ($thread->isBounce()) {
            return 'bounce';
        }
        $headers = (string) $thread->headers;
        if (self::headerReason($headers)) {
            return 'auto_submitted';
        }
        if (self::isNoReplyAddress($email)) {
            return 'no_reply_address';
        }
        if (self::isOwnAddress($email, $conversation->mailbox)) {
            return 'own_address';
        }
        return null;
    }

    public static function normaliseEmail($email)
    {
        return mb_strtolower(trim((string) $email));
    }

    public static function isNoReplyAddress($email)
    {
        $email = self::normaliseEmail($email);
        $at = strrpos($email, '@');
        $local = $at === false ? $email : substr($email, 0, $at);
        return (bool) preg_match(self::NO_REPLY_PATTERN, $local);
    }

    /** Any address of this mailbox or any other mailbox on the instance, aliases included. */
    public static function isOwnAddress($email, $mailbox = null)
    {
        $email = self::normaliseEmail($email);
        $mailboxes = \App\Mailbox::all();
        if ($mailbox && !$mailboxes->contains('id', $mailbox->id)) {
            $mailboxes->push($mailbox);
        }
        foreach ($mailboxes as $mb) {
            foreach ($mb->getEmails() as $own) {
                if (self::normaliseEmail($own) === $email) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Parse raw headers into lower-case name => list of values (folded lines joined).
     */
    public static function parseHeaders($raw)
    {
        $out = [];
        $current = null;
        foreach (preg_split('/\r\n|\n|\r/', (string) $raw) as $line) {
            if ($line === '') {
                // End of the header block.
                if ($current !== null) {
                    break;
                }
                continue;
            }
            if (($line[0] === ' ' || $line[0] === "\t") && $current !== null) {
                $n = count($out[$current]) - 1;
                $out[$current][$n] .= ' ' . trim($line);
                continue;
            }
            $parts = explode(':', $line, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $current = strtolower(trim($parts[0]));
            $out[$current][] = trim($parts[1]);
        }
        return $out;
    }

    /**
     * The header that marks the message as automatic, or null.
     */
    public static function headerReason($raw)
    {
        $h = self::parseHeaders($raw);
        foreach ($h['auto-submitted'] ?? [] as $v) {
            // RFC 3834: anything but "no" is automatic. Strip comments.
            $v = strtolower(trim(preg_replace('/\(.*?\)/', '', $v)));
            if ($v !== 'no') {
                return 'auto-submitted';
            }
        }
        foreach ($h['x-auto-response-suppress'] ?? [] as $v) {
            if (trim($v) !== '') {
                return 'x-auto-response-suppress';
            }
        }
        foreach (['precedence', 'x-precedence'] as $name) {
            foreach ($h[$name] ?? [] as $v) {
                if (in_array(strtolower(trim($v)), self::PRECEDENCE_SUPPRESS, true)) {
                    return $name;
                }
            }
        }
        foreach (['x-autoreply', 'x-autorespond', 'x-autoresponder', 'list-id', 'list-unsubscribe'] as $name) {
            if (!empty($h[$name])) {
                return $name;
            }
        }
        foreach ($h['return-path'] ?? [] as $v) {
            if (trim($v) === '<>') {
                return 'return-path';
            }
        }
        // Whatever else core counts as an auto-responder. Core is stricter in
        // one place: any Auto-Submitted header counts, even "no". The module
        // never sends where core would not.
        $head = preg_split('/\r?\n\r?\n/', (string) $raw, 2)[0];
        if (\MailHelper::isAutoResponder($head)) {
            return 'core';
        }
        return null;
    }
}

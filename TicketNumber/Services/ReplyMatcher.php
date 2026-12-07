<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Services;

use App\Conversation;
use App\Thread;
use Modules\TicketNumber\Entities\Reference;

/**
 * Fallback matching of customer replies by a reference in the subject.
 *
 * Core matches replies by Message-ID headers (In-Reply-To, References and a
 * body marker). This only runs when core found nothing and the mailbox admin
 * turned it on. A subject reference is easy to guess, so the rules are strict:
 *
 * - only the first reference-shaped token near the start of the subject is
 *   read, and only the module's own references (never core's [#123])
 * - the conversation must be in the receiving mailbox and not deleted
 * - the From header (not Reply-To) must be the conversation's customer, and
 *   the address core records as the sender must be that same address
 * - the incoming To and Cc are dropped, so a subject match never adds
 *   recipients to the conversation
 */
class ReplyMatcher
{
    const TYPE_REFERENCE = 'reference';

    /** How much of the subject is searched for a reference. */
    const SCAN_LENGTH = 200;

    /** Bracketed token: [CC-00042] or [#CC-00042]. */
    const BRACKET_PATTERN = '/\[\s*(#?)\s*([A-Za-z0-9][A-Za-z0-9._\/-]{0,63})\s*\]/';

    /**
     * The reference a subject points at: the first bracketed token that can be
     * a module reference. A reference always contains its number and is never
     * digits only, so tags such as [EXTERNAL] and core numbers such as [#123]
     * are skipped. Only one token is ever returned, so a subject packed with
     * references cannot be used to probe many conversations.
     *
     * @return array empty, or [['type' => 'reference', 'value' => string]]
     */
    public static function extractTokens($subject)
    {
        if (!is_string($subject) || $subject === '') {
            return [];
        }
        $subject = mb_substr($subject, 0, self::SCAN_LENGTH);

        preg_match_all(self::BRACKET_PATTERN, $subject, $m, PREG_SET_ORDER);
        foreach ($m as $hit) {
            $value = $hit[2];
            if (!ctype_digit($value) && preg_match('/\d/', $value)) {
                return [['type' => self::TYPE_REFERENCE, 'value' => $value]];
            }
        }
        return [];
    }

    /**
     * Find the conversation a header-less customer reply belongs to.
     *
     * @param string $from the From header address of the message
     * @return Conversation|null
     */
    public static function findConversation($mailbox, $subject, $from)
    {
        if (!$mailbox || !$from) {
            return null;
        }
        $tokens = self::extractTokens($subject);
        if (!$tokens) {
            return null;
        }
        $candidates = self::candidates($mailbox->id, $tokens[0]);
        // Ambiguous (possible after conversations moved between mailboxes): no match.
        if ($candidates->count() !== 1) {
            return null;
        }
        $conversation = $candidates->first();
        return self::isCustomer($conversation, $from) ? $conversation : null;
    }

    protected static function candidates($mailbox_id, array $token)
    {
        $ids = Reference::where('reference', $token['value'])->pluck('conversation_id')->all();
        if (!$ids) {
            return collect();
        }
        return Conversation::where('conversations.mailbox_id', (int) $mailbox_id)
            ->where('conversations.state', '!=', Conversation::STATE_DELETED)
            ->whereIn('conversations.id', $ids)
            ->limit(2)
            ->get();
    }

    /**
     * Whether $email is the conversation's customer: its customer email, or
     * another address stored for the same customer (core's participant check
     * accepts these too). Cc, Bcc and other people on the thread do not count.
     */
    public static function isCustomer(Conversation $conversation, $email)
    {
        $email = \App\Email::sanitizeEmail($email);
        if (!$email) {
            return false;
        }
        if ($conversation->customer_email && \App\Email::sanitizeEmail($conversation->customer_email) === $email) {
            return true;
        }
        return $conversation->customer_id
            && \App\Email::where('customer_id', $conversation->customer_id)->where('email', $email)->exists();
    }

    /**
     * The address in the message's From header, sanitized. Null when the
     * header is missing or names more than one address.
     */
    public static function fromHeader($message)
    {
        if (!is_object($message)) {
            return null;
        }
        try {
            $list = $message->getFrom();
        } catch (\Throwable $e) {
            return null;
        }
        if (is_object($list) && method_exists($list, 'get')) {
            $list = $list->get();
        }
        if (!is_array($list) || count($list) !== 1) {
            return null;
        }
        $item = reset($list);
        $mail = is_object($item) ? ($item->mail ?? null) : $item;
        if (!is_string($mail)) {
            return null;
        }
        return \App\Email::sanitizeEmail($mail) ?: null;
    }

    /**
     * The fetch_emails.data_to_save filter. Fills in prev_thread when core's
     * header matching found nothing.
     */
    public static function filterFetchedData($data)
    {
        if (!is_array($data) || !empty($data['prev_thread'])) {
            return $data;
        }
        if (empty($data['message_from_customer']) || !empty($data['is_bounce']) || empty($data['mailbox'])) {
            return $data;
        }
        $setting = TicketNumbers::settings($data['mailbox']->id);
        if (!$setting || !$setting->match_subject) {
            return $data;
        }

        try {
            // Core takes the sender from Reply-To when there is one. Anyone can
            // write any Reply-To, so use the From header, and refuse when core
            // would record a different sender than From.
            $from = self::fromHeader($data['message'] ?? null);
            if (!$from || \App\Email::sanitizeEmail((string) ($data['from'] ?? '')) !== $from) {
                return $data;
            }
            $conversation = self::findConversation($data['mailbox'], $data['subject'] ?? '', $from);
            if (!$conversation) {
                return $data;
            }
            $thread = Thread::where('conversation_id', $conversation->id)
                ->where('state', Thread::STATE_PUBLISHED)
                ->whereIn('type', [Thread::TYPE_MESSAGE, Thread::TYPE_CUSTOMER])
                ->orderBy('id', 'desc')
                ->first();
            if ($thread) {
                $data['prev_thread'] = $thread;
                // Core merges a matched reply's To and Cc into the conversation's
                // Cc, which staff replies then go to. A subject match must never
                // add recipients.
                $data['to'] = [$data['mailbox']->email];
                $data['cc'] = [];
                $data['bcc'] = [];
            }
        } catch (\Throwable $e) {
            \Log::error('TicketNumber: subject matching failed: ' . $e->getMessage());
        }
        return $data;
    }
}

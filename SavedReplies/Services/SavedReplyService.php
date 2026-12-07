<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Services;

use App\Conversation;
use App\User;
use Modules\SavedReplies\Entities\SavedReply;

class SavedReplyService
{
    /**
     * Clean a reply body the same way core cleans a mailbox auto-reply and
     * signature: HTML Purifier with core's whitelist, keep {%var%} placeholders
     * that the purifier URL-encodes inside links, then strip dangerous tags.
     */
    public static function sanitize($html)
    {
        $html = \Helper::purifyHtml((string) $html);
        $html = strtr($html, [
            '%7B%25' => '{%',
            '%25%7D' => '%}',
        ]);
        return \Helper::stripDangerousTags($html);
    }

    /** Does the cleaned body still hold something worth inserting? */
    public static function isBlank($html)
    {
        if (preg_match('#<img\b#i', (string) $html)) {
            return false;
        }
        $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\s\x{00A0}\x{200B}]+/u', '', $text);
        return $text === '';
    }

    /** Plain-text preview of a body for lists. Escape it when printing. */
    public static function preview($html, $length = 120)
    {
        $text = html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</(p|div|li)>#i', ' ', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        return mb_strlen($text) > $length ? mb_substr($text, 0, $length) . '...' : $text;
    }

    /**
     * Check input for a create or update. Returns [errors, clean data].
     * $existing is the reply being edited, or null when creating.
     */
    public static function validate(array $input, User $user, ?SavedReply $existing = null)
    {
        $errors = [];
        // Form fields are strings. Anything else (name[]=x) counts as empty.
        $name = trim(self::stringInput($input['name'] ?? ''));
        $raw_body = self::stringInput($input['body'] ?? '');
        $mailbox_id = $input['mailbox_id'] ?? null;
        if (is_int($mailbox_id)) {
            $mailbox_id = (string) $mailbox_id;
        }
        if ($mailbox_id !== null && !is_string($mailbox_id)) {
            $errors['mailbox_id'] = 'Pick a mailbox.';
        } elseif ($mailbox_id === '' || $mailbox_id === '0') {
            $mailbox_id = null;
        }

        if ($name === '') {
            $errors['name'] = 'Enter a name.';
        } elseif (mb_strlen($name) > config('sr_replies.name_max', 150)) {
            $errors['name'] = 'The name is too long.';
        }

        if (mb_strlen($raw_body) > config('sr_replies.body_max', 65000)) {
            $errors['body'] = 'The text is too long.';
            $body = '';
        } else {
            $body = self::sanitize($raw_body);
            if (self::isBlank($body)) {
                $errors['body'] = 'Enter the reply text.';
            }
        }

        if ($mailbox_id !== null && !isset($errors['mailbox_id'])) {
            if (!self::idInput($mailbox_id) || !\App\Mailbox::find(self::idInput($mailbox_id))) {
                $errors['mailbox_id'] = 'Pick a mailbox.';
            } else {
                $mailbox_id = self::idInput($mailbox_id);
            }
        }
        if (!isset($errors['mailbox_id'])) {
            if (!SavedReply::canUseScope($user, $mailbox_id)) {
                $errors['mailbox_id'] = 'You do not have access to that mailbox.';
            } elseif (!SavedReply::canSaveToScope($user, $mailbox_id)) {
                $errors['mailbox_id'] = 'You are not allowed to change shared saved replies.';
            }
        }

        return [$errors, ['name' => $name, 'body' => $body, 'mailbox_id' => isset($errors['mailbox_id']) ? null : $mailbox_id]];
    }

    /** A request value as a string; arrays and other shapes become ''. */
    public static function stringInput($value)
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        return '';
    }

    /**
     * A request value as a positive id, or 0. Only digit strings and
     * integers count; arrays, "1abc" and the like are 0.
     */
    public static function idInput($value)
    {
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }
        if (is_string($value) && $value !== '' && strlen($value) <= 10 && ctype_digit($value)) {
            return (int) $value;
        }
        return 0;
    }

    /**
     * Create or update after validate(). The caller has checked canEdit() on
     * $existing. A reply made personal belongs to the user making it so.
     */
    public static function save(array $data, User $user, ?SavedReply $existing = null)
    {
        $reply = $existing ?: new SavedReply();
        $reply->name = $data['name'];
        $reply->body = $data['body'];
        $reply->mailbox_id = $data['mailbox_id'];
        if (!$existing || $reply->isPersonal()) {
            $reply->user_id = $user->id;
        }
        $reply->save();
        return $reply;
    }

    /**
     * Body ready to insert into a conversation's editor: core's own variable
     * substitution (the one used for signatures, values HTML-escaped), then the
     * dangerous-tag strip core applies to processed signatures.
     */
    public static function render(SavedReply $reply, Conversation $conversation, User $user)
    {
        $html = $conversation->replaceTextVars($reply->body, ['user' => $user], true);
        return \Helper::stripDangerousTags($html);
    }

    /** Can this reply be inserted into a conversation of this mailbox? */
    public static function appliesToMailbox(SavedReply $reply, $mailbox_id)
    {
        return $reply->isPersonal() || (int) $reply->mailbox_id === (int) $mailbox_id;
    }

    public static function userDeleted($user)
    {
        if ($user) {
            SavedReply::whereNull('mailbox_id')->where('user_id', $user->id)->delete();
        }
    }

    public static function mailboxDeleted($mailbox)
    {
        if ($mailbox) {
            SavedReply::where('mailbox_id', $mailbox->id)->delete();
        }
    }
}

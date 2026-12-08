<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber;

use Modules\TicketNumber\Entities\MailboxSetting;
use Modules\TicketNumber\Entities\Reference;
use Modules\TicketNumber\Services\ReplyMatcher;
use Modules\TicketNumber\Services\TicketNumbers;

/**
 * Every hook the module registers. Named static methods (not closures) so a
 * test can unregister one and check core behaviour without it.
 */
class Hooks
{
    /** [hook, method, priority, args] */
    const FILTERS = [
        ['email.reply_to_customer.subject', 'customerSubject', 20, 3],
        ['email.auto_reply.subject', 'autoReplySubject', 20, 2],
        ['email.user_notification.subject', 'staffSubject', 20, 2],
        ['fetch_emails.data_to_save', 'fetchedData', 20, 1],
        ['search.conversations.or_where', 'searchOrWhere', 20, 3],
        ['conversations_table.preload_table_data', 'preloadTable', 20, 1],
    ];

    const ACTIONS = [
        ['conversations_table.col_before_conv_number', 'tableCol', 20, 0],
        ['conversations_table.th_before_conv_number', 'tableTh', 20, 0],
        ['conversations_table.td_before_conv_number', 'tableTd', 20, 1],
        ['conversation.after_subject', 'viewBadge', 20, 2],
        ['layout.head', 'css', 20, 0],
        ['mailboxes.settings.menu', 'settingsMenu', 20, 1],
        ['conversations.before_delete_forever', 'deletedForever', 20, 1],
        ['mailbox.deleted', 'mailboxDeleted', 20, 1],
    ];

    /** @var bool|null whether any mailbox has references, per request */
    protected static $any = null;

    /** @var bool */
    protected static $active = false;

    /** @var bool */
    protected static $model_listener = false;

    public static function register()
    {
        foreach (self::FILTERS as $f) {
            \Eventy::addFilter($f[0], [self::class, $f[1]], $f[2], $f[3]);
        }
        foreach (self::ACTIONS as $a) {
            \Eventy::addAction($a[0], [self::class, $a[1]], $a[2], $a[3]);
        }
        // Eloquent listeners cannot be removed one at a time, so the listener
        // is added once and checks the active flag.
        if (!self::$model_listener) {
            self::$model_listener = true;
            \App\Conversation::saved(function ($conversation) {
                if (self::$active) {
                    TicketNumbers::onSaved($conversation);
                }
            });
        }
        self::$active = true;
    }

    /**
     * Take every hook off again. FreeScout itself never calls this (a disabled
     * module is simply not booted); tests use it to check core behaviour
     * without the module.
     */
    public static function unregister()
    {
        foreach (self::FILTERS as $f) {
            \Eventy::removeFilter($f[0], [self::class, $f[1]], $f[2]);
        }
        foreach (self::ACTIONS as $a) {
            \Eventy::removeAction($a[0], [self::class, $a[1]], $a[2]);
        }
        self::$active = false;
        self::reset();
    }

    public static function reset()
    {
        self::$any = null;
        TicketNumbers::clearCache();
    }

    /**
     * Show the ticket column only once some mailbox uses the module.
     */
    protected static function anyInUse()
    {
        if (self::$any === null) {
            self::$any = MailboxSetting::whereNotNull('format')->exists() || Reference::exists();
        }
        return self::$any;
    }

    /** Append " [REF]" once, if not already present anywhere in the subject. */
    public static function withReference($subject, $conversation)
    {
        $ref = TicketNumbers::referenceFor($conversation);
        if (!$ref) {
            return $subject;
        }
        $tag = '[' . $ref . ']';
        if (stripos((string) $subject, $tag) !== false) {
            return $subject;
        }
        return rtrim((string) $subject) . ' ' . $tag;
    }

    protected static function customerSubjectsOn($conversation)
    {
        if (!$conversation || !$conversation->mailbox_id) {
            return false;
        }
        $setting = TicketNumbers::settings($conversation->mailbox_id);
        return $setting && $setting->customer_subject;
    }

    public static function customerSubject($subject, $conversation = null, $thread = null)
    {
        return self::customerSubjectsOn($conversation) ? self::withReference($subject, $conversation) : $subject;
    }

    public static function autoReplySubject($subject, $conversation = null)
    {
        return self::customerSubjectsOn($conversation) ? self::withReference($subject, $conversation) : $subject;
    }

    /**
     * Staff notifications: core builds "[#123] Subject". Show "[#123 CC-00042] Subject"
     * so the core number staff search by stays visible.
     */
    public static function staffSubject($subject, $conversation = null)
    {
        $ref = TicketNumbers::referenceFor($conversation);
        if (!$ref) {
            return $subject;
        }
        $core = '[#' . $conversation->number . ']';
        if (strpos((string) $subject, $core) === 0) {
            return '[#' . $conversation->number . ' ' . $ref . ']' . substr($subject, strlen($core));
        }
        return $subject;
    }

    public static function fetchedData($data)
    {
        return ReplyMatcher::filterFetchedData($data);
    }

    /** Let staff search by reference ("CC-00042"). */
    public static function searchOrWhere($query, $filters = [], $q = '')
    {
        $q = trim((string) $q, " \t[]#");
        if ($q !== '' && mb_strlen($q) <= 64 && !ctype_digit($q)) {
            $query->orWhereIn('conversations.id', Reference::select('conversation_id')->where('reference', $q));
        }
        return $query;
    }

    /** Load the references for a whole page of the conversations table in one query. */
    public static function preloadTable($conversations)
    {
        if (self::anyInUse()) {
            TicketNumbers::preload($conversations);
        }
        return $conversations;
    }

    public static function tableCol()
    {
        if (self::anyInUse()) {
            echo '<col class="tn-col">';
        }
    }

    public static function tableTh()
    {
        if (self::anyInUse()) {
            echo '<th class="tn-col"><span>' . e(__('Ticket')) . '</span></th>';
        }
    }

    public static function tableTd($conversation)
    {
        if (!self::anyInUse()) {
            return;
        }
        $ref = TicketNumbers::referenceFor($conversation);
        echo '<td class="tn-col">';
        if ($ref) {
            echo '<a href="' . e($conversation->url()) . '" class="tn-ref">' . e($ref) . '</a>';
        }
        echo '</td>';
    }

    public static function viewBadge($conversation, $mailbox = null)
    {
        $ref = TicketNumbers::referenceFor($conversation);
        if ($ref) {
            echo view('ticketnumber::partials.badge', ['reference' => $ref])->render();
        }
    }

    public static function css()
    {
        echo '<style' . \Helper::cspNonceAttr() . '>'
            . '.table-conversations .tn-col{width:118px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
            . '.table-conversations td.tn-col a{color:#566675;font-size:12.5px;font-variant-numeric:tabular-nums;letter-spacing:.01em}'
            . '.table-conversations td.tn-col a:hover,.table-conversations td.tn-col a:focus{color:#0068bd}'
            . '@media (max-width:1000px){.table-conversations .tn-col{display:none!important}}'
            . '.tn-badge{display:inline-flex;align-items:center;gap:5px;margin-left:8px;padding:1px 9px;border-radius:999px;background:#eef4fb;border:1px solid #c4dbf2;color:#0b4f8a;font-size:12.5px;font-weight:600;line-height:1.6;vertical-align:middle;white-space:nowrap;font-variant-numeric:tabular-nums}'
            . '.tn-badge .glyphicon{font-size:10px;top:0}'
            . '</style>';
    }

    public static function settingsMenu($mailbox)
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            return;
        }
        $active = \Route::currentRouteName() === 'ticketnumber.settings' ? ' class="active"' : '';
        echo '<li' . $active . '><a href="' . e(route('ticketnumber.settings', ['id' => $mailbox->id])) . '"><i class="glyphicon glyphicon-tag"></i> ' . e(__('Ticket Numbers')) . '</a></li>';
    }

    public static function deletedForever($conversation_ids)
    {
        TicketNumbers::onDeletedForever($conversation_ids);
    }

    public static function mailboxDeleted($mailbox)
    {
        if ($mailbox && $mailbox->id) {
            TicketNumbers::onMailboxDeleted($mailbox->id);
        }
    }
}

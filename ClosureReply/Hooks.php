<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply;

use Modules\ClosureReply\Services\ClosedNotices;
use Modules\ClosureReply\Services\Settings;

/**
 * Every hook the module registers, as named static methods so tests can take
 * one off and check core behaviour without it.
 */
class Hooks
{
    /** [hook, method, priority, args] */
    const FILTERS = [
        ['autoreply.should_send', 'coreShouldSend', 20, 2],
    ];

    const ACTIONS = [
        ['conversation.created_by_customer', 'createdByCustomer', 20, 3],
        ['mailboxes.settings.menu', 'settingsMenu', 20, 1],
        ['mailbox.deleted', 'mailboxDeleted', 20, 1],
    ];

    public static function register()
    {
        foreach (self::FILTERS as $f) {
            \Eventy::addFilter($f[0], [self::class, $f[1]], $f[2], $f[3]);
        }
        foreach (self::ACTIONS as $a) {
            \Eventy::addAction($a[0], [self::class, $a[1]], $a[2], $a[3]);
        }
    }

    public static function unregister()
    {
        foreach (self::FILTERS as $f) {
            \Eventy::removeFilter($f[0], [self::class, $f[1]], $f[2]);
        }
        foreach (self::ACTIONS as $a) {
            \Eventy::removeAction($a[0], [self::class, $a[1]], $a[2]);
        }
        ClosedNotices::reset();
    }

    /**
     * Core asks before queueing its own auto-reply for a new conversation.
     * While the mailbox is closed the closed notice replaces it.
     */
    public static function coreShouldSend($send, $conversation = null)
    {
        if (!$send || !$conversation) {
            return $send;
        }
        return ClosedNotices::coreMaySend($conversation);
    }

    public static function createdByCustomer($conversation, $thread = null, $customer = null)
    {
        try {
            ClosedNotices::handleNew($conversation, $thread, $customer);
        } catch (\Throwable $e) {
            // Never break saving the customer's email over a notice.
            \Helper::logException($e, 'ClosureReply');
        }
    }

    public static function settingsMenu($mailbox)
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            return;
        }
        $active = in_array(\Route::currentRouteName(), ['closurereply.settings', 'closurereply.preview'], true) ? ' class="active"' : '';
        echo '<li' . $active . '><a href="' . e(route('closurereply.settings', ['id' => $mailbox->id])) . '"><i class="glyphicon glyphicon-calendar"></i> ' . e(__('Closures')) . '</a></li>';
    }

    public static function mailboxDeleted($mailbox)
    {
        if ($mailbox && $mailbox->id) {
            Settings::onMailboxDeleted($mailbox->id);
        }
    }
}

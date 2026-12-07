<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Tests;

use App\Notifications\WebsiteNotification;
use App\Subscription;
use App\Thread;
use Illuminate\Notifications\SendQueuedNotifications;
use Modules\Mentions\Services\MentionService;

abstract class TestCase extends \FreeScoutModules\Harness\TestCase
{
    private $delivered = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Core caches some user queries forever; keep tests off the shared
        // file cache so they neither read nor leave stale entries.
        app('cache')->setDefaultDriver('array');
        app('cache')->store('array')->flush();
        // Jobs and queued notifications are captured, never run, so no mail
        // can leave. Website (bell) notifications are run by hand in bell().
        \Queue::fake();
        MentionService::$pending = [];
        Subscription::$occurred_events = [];
    }

    protected function tearDown(): void
    {
        MentionService::$pending = [];
        Subscription::$occurred_events = [];
        parent::tearDown();
    }

    /** A user with access to $mailbox. */
    protected function member($mailbox, $name = null)
    {
        $u = $this->makeUser(false, $name);
        $mailbox->users()->attach($u->id);

        return $u;
    }

    protected function conv($mailbox)
    {
        return $this->incoming($mailbox, $this->makeCustomer());
    }

    /** Marker as the editor inserts it. */
    protected function tag($user_or_id, $text = null)
    {
        $id = is_object($user_or_id) ? $user_or_id->id : $user_or_id;
        $text = $text ?? (is_object($user_or_id) ? $user_or_id->getFullName() : 'Someone');

        return '<span class="fs-mention" data-mention-id="' . $id . '" contenteditable="false">@' . e($text) . '</span>';
    }

    protected function note($conversation, $author, $body)
    {
        $conversation->createUserThread($author, $body, ['type' => Thread::TYPE_NOTE]);

        return $this->lastThread($conversation);
    }

    protected function reply($conversation, $author, $body)
    {
        $conversation->createUserThread($author, $body, ['type' => Thread::TYPE_MESSAGE]);

        return $this->lastThread($conversation);
    }

    protected function lastThread($conversation)
    {
        return Thread::where('conversation_id', $conversation->id)->orderBy('id', 'desc')->first();
    }

    /** What the end of the web request does: core's subscription step. */
    protected function process()
    {
        Subscription::processEvents();
    }

    /**
     * User ids in every email notification job that was queued, with
     * repeats, so a double send shows up as a repeated id.
     */
    protected function emailedIds()
    {
        $ids = [];
        foreach (\Queue::pushed(\App\Jobs\SendNotificationToUsers::class) as $job) {
            foreach ($job->users as $u) {
                $ids[] = $u->id;
            }
        }
        sort($ids);

        return $ids;
    }

    /**
     * Deliver the queued website notifications into the notifications table
     * (as the queue worker would) and return the rows for $user.
     */
    protected function bell($user)
    {
        foreach (\Queue::pushed(SendQueuedNotifications::class) as $job) {
            if ($job->notification instanceof WebsiteNotification && !in_array($job, $this->delivered, true)) {
                $job->handle(app(\Illuminate\Notifications\ChannelManager::class));
                $this->delivered[] = $job;
            }
        }

        return \DB::table('notifications')
            ->where('notifiable_type', \App\User::class)
            ->where('notifiable_id', $user->id)
            ->get();
    }
}

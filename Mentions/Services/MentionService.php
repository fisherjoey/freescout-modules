<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Services;

use App\Conversation;
use App\Mailbox;
use App\Subscription;
use App\Thread;
use App\User;

/**
 * Who may be mentioned, and how mentions turn into core notifications.
 *
 * Notifications are not sent here. A saved note is queued by
 * conversation.note_added; when core processes subscription events at the end
 * of the request, the subscription.users_to_notify filter adds the mentioned
 * users to core's recipient lists. Core then sends the bell notification, the
 * browser push and the email exactly as it does for its own events.
 */
class MentionService
{
    /**
     * Subscription event id for "I am mentioned in a note" (email medium).
     * Core uses ids up to 13 and has reserved 15; this one is well clear.
     */
    const EVENT_MENTIONED = 140;

    /**
     * Notes whose mentions still have to be handed to core's notification
     * step: note id => conversation id.
     *
     * A note is only kept while core holds a matching notification event in
     * its own list (Subscription::$occurred_events), and the list is emptied
     * whenever core finishes a batch of events. So in a long-running process
     * (a queue worker, for example) a note can never be picked up by a later,
     * unrelated note event.
     *
     * @var array<int, int>
     */
    public static $pending = [];

    /**
     * Users who may be mentioned in a conversation (or, before one exists, in
     * a mailbox): active users with access to the mailbox who can also view
     * the conversation.
     */
    public static function eligibleUsers($target)
    {
        [$mailbox, $conversation] = self::resolveTarget($target);
        if (!$mailbox) {
            return collect();
        }
        // Admins plus the mailbox's members. Queried directly: core's
        // usersHavingAccess() goes through the query cache.
        $member_ids = $mailbox->users()->pluck('users.id')->all();
        $users = User::where('status', User::STATUS_ACTIVE)
            ->where(function ($q) use ($member_ids) {
                $q->where('role', User::ROLE_ADMIN)->orWhereIn('id', $member_ids ?: [0]);
            })
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        return $users->filter(function ($user) use ($mailbox, $conversation) {
            return $mailbox->userHasAccess($user->id, $user) && self::canBeMentioned($user, $conversation);
        })->values();
    }

    /**
     * Single-user version of eligibleUsers(). Mailbox access is checked with
     * core's Mailbox::userHasAccess() and then again through the conversation
     * policy, rather than trusting either alone.
     */
    public static function isEligible($user, $target)
    {
        if (!$user instanceof User || !$user->id) {
            return false;
        }
        [$mailbox, $conversation] = self::resolveTarget($target);
        if (!$mailbox || !$user->isActive()) {
            return false;
        }
        if (!$mailbox->userHasAccess($user->id, $user)) {
            return false;
        }

        return self::canBeMentioned($user, $conversation);
    }

    private static function canBeMentioned(User $user, $conversation)
    {
        if (!$user->isActive()) {
            return false;
        }
        if ($conversation && !$user->can('view', $conversation)) {
            return false;
        }

        return true;
    }

    private static function resolveTarget($target)
    {
        if ($target instanceof Conversation) {
            return [$target->mailbox, $target];
        }
        if ($target instanceof Mailbox) {
            return [$target, null];
        }

        return [null, null];
    }

    /**
     * Rewrite the markers in a thread body before it is saved.
     * Notes keep valid mentions in canonical form; every other thread type
     * that reaches a customer loses its markers.
     */
    public static function prepareBody(Thread $thread)
    {
        if (!MentionParser::mayContainMarker($thread->body)) {
            return;
        }
        if ($thread->type == Thread::TYPE_NOTE) {
            $conversation = $thread->conversation_id ? Conversation::find($thread->conversation_id) : null;
            if (!$conversation) {
                $thread->body = MentionParser::strip($thread->body);

                return;
            }
            $thread->body = MentionParser::normalize($thread->body, function ($id) use ($conversation) {
                $user = User::find($id);

                return self::isEligible($user, $conversation) ? $user->getFullName() : null;
            });
        } elseif ($thread->type == Thread::TYPE_MESSAGE) {
            $thread->body = MentionParser::strip($thread->body);
        }
    }

    /**
     * Users a saved note mentions who should be notified: eligible, not the
     * author, each once. Parses the stored body; nothing from the client is
     * trusted.
     *
     * @return User[]
     */
    public static function mentionedUsers(Thread $note, $conversation = null)
    {
        if ($note->type != Thread::TYPE_NOTE || $note->state != Thread::STATE_PUBLISHED) {
            return [];
        }
        $conversation = $conversation ?: Conversation::find($note->conversation_id);
        if (!$conversation) {
            return [];
        }
        $ids = MentionParser::extractIds($note->body);
        $ids = array_values(array_diff($ids, [(int) $note->created_by_user_id]));
        if (!$ids) {
            return [];
        }
        $result = [];
        foreach (User::whereIn('id', $ids)->get() as $user) {
            if (self::isEligible($user, $conversation)) {
                $result[$user->id] = $user;
            }
        }

        return array_values($result);
    }

    /**
     * conversation.note_added: remember the note until core processes events.
     * Core fires this right after it has registered (or decided not to
     * register) the note's notification event. Notes without such an event,
     * like forward notes and imported notes, are not remembered.
     */
    public static function noteAdded($conversation, $thread)
    {
        if (!$thread || !$thread->id || $thread->type != Thread::TYPE_NOTE || !$conversation) {
            return;
        }
        if (!self::coreHasNoteEvent($conversation->id)) {
            return;
        }
        self::$pending[(int) $thread->id] = (int) $conversation->id;
    }

    private static function coreHasNoteEvent($conversation_id)
    {
        foreach (Subscription::$occurred_events as $event) {
            if (($event['event_type'] ?? null) == Subscription::EVENT_TYPE_USER_ADDED_NOTE
                && !empty($event['conversation'])
                && (int) $event['conversation']->id === (int) $conversation_id
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * subscription.process_events: core has finished a batch and emptied its
     * event list. Anything still pending belonged to that batch.
     */
    public static function eventsProcessed()
    {
        self::$pending = [];
    }

    /**
     * subscription.users_to_notify: add mentioned users to core's lists.
     *
     * Everyone mentioned goes to the menu (bell) list. Those who keep the
     * "mentioned" email subscription also go to the email list, which core
     * uses for the email job, the bell and the browser push. A user already in
     * a list is not added again, so nobody gets two of anything.
     */
    public static function addMentionedUsers($users_to_notify, $event_type, $events, $thread)
    {
        if ($event_type != Subscription::EVENT_TYPE_USER_ADDED_NOTE || !$thread || !is_array($users_to_notify)) {
            return $users_to_notify;
        }
        $conversation_id = (int) $thread->conversation_id;
        $note_ids = array_keys(self::$pending, $conversation_id, true);
        foreach ($note_ids as $note_id) {
            unset(self::$pending[$note_id]);
        }
        if (!$note_ids) {
            return $users_to_notify;
        }
        $conversation = Conversation::find($conversation_id);
        if (!$conversation) {
            return $users_to_notify;
        }

        foreach (Thread::whereIn('id', $note_ids)->get() as $note) {
            foreach (self::mentionedUsers($note, $conversation) as $user) {
                $users_to_notify = self::addTo($users_to_notify, Subscription::MEDIUM_MENU, $user);
                if (self::wantsEmail($user)) {
                    $users_to_notify = self::addTo($users_to_notify, Subscription::MEDIUM_EMAIL, $user);
                }
            }
        }

        return $users_to_notify;
    }

    private static function addTo(array $lists, $medium, User $user)
    {
        foreach ($lists[$medium] ?? [] as $existing) {
            if ($existing->id == $user->id) {
                return $lists;
            }
        }
        $lists[$medium][] = $user;

        return $lists;
    }

    public static function wantsEmail(User $user)
    {
        return Subscription::where('user_id', $user->id)
            ->where('medium', Subscription::MEDIUM_EMAIL)
            ->where('event', self::EVENT_MENTIONED)
            ->exists();
    }

    /**
     * Whether a note mentions the given user (used for the bell text).
     */
    public static function noteMentions(Thread $thread, $user)
    {
        if (!$user || $thread->type != Thread::TYPE_NOTE) {
            return false;
        }

        return in_array((int) $user->id, MentionParser::extractIds($thread->body), true);
    }
}

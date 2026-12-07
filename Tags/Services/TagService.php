<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Services;

use Modules\Tags\Entities\Tag;

class TagService
{
    /** Thread action types for the line items. Kept well above core's (1-11). */
    const ACTION_TAG_ADDED = 201;
    const ACTION_TAG_REMOVED = 202;

    const LINK_TABLE = 'tg_conversation_tag';

    /**
     * Actions fired inside attach(). They let tests put a concurrent
     * request's write at the exact point a race would hit.
     */
    const HOOK_BEFORE_LOCK = 'tags.attach.before_lock';
    const HOOK_BEFORE_LINK_INSERT = 'tags.attach.before_link_insert';

    /** Tags preloaded for a conversations table: conversation_id => Tag[] */
    private static $preloaded = [];

    /**
     * Trim, turn control characters and runs of whitespace into one space.
     */
    public static function normalize($name)
    {
        if (!is_string($name) && !is_numeric($name)) {
            return '';
        }
        $name = preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', (string) $name);
        if ($name === null) {
            // Invalid UTF-8.
            return '';
        }
        $name = preg_replace('/\s+/u', ' ', $name);
        return trim($name);
    }

    /**
     * Normalise a name and check the limits. Returns the clean name.
     */
    public static function validName($name)
    {
        $name = self::normalize($name);
        if ($name === '') {
            throw new TagException(__('A tag name cannot be empty.'));
        }
        if (mb_strlen($name, 'UTF-8') > Tag::MAX_NAME_LENGTH) {
            throw new TagException(__('A tag name can be at most :max characters.', ['max' => Tag::MAX_NAME_LENGTH]));
        }
        return $name;
    }

    public static function validColor($color)
    {
        if ($color === null || $color === '') {
            return null;
        }
        if (!is_string($color) || !array_key_exists($color, Tag::$colors)) {
            throw new TagException(__('Unknown colour.'));
        }
        return $color;
    }

    public static function findOrCreate($name, $color = null)
    {
        $name = self::validName($name);
        $tag = Tag::findByName($name);
        if ($tag) {
            return $tag;
        }
        $color = self::validColor($color);
        try {
            // Savepoint, so a duplicate key does not abort an enclosing
            // transaction on PostgreSQL.
            return \DB::transaction(function () use ($name, $color) {
                return Tag::create(['name' => $name, 'name_key' => Tag::key($name), 'color' => $color]);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // Created by someone else a moment ago. A locking read sees rows
            // committed after this transaction's snapshot (MySQL).
            $tag = Tag::where('name_key', Tag::key($name))->lockForUpdate()->first();
            if ($tag) {
                return $tag;
            }
            throw $e;
        }
    }

    /**
     * Tag a conversation. Creates the tag if it is new. Adding a tag the
     * conversation already has does nothing, also when another request added
     * it at the same moment.
     *
     * Attaching by name works the same way whether or not the tag already
     * exists elsewhere, so it cannot be used to find out which names exist.
     */
    public static function attach($conversation, $name, $user = null)
    {
        $name = self::validName($name);
        $max = Tag::MAX_PER_CONVERSATION;
        $full = __('A conversation can have at most :max tags.', ['max' => $max]);

        // Quick checks without locks. The real ones are repeated below.
        $existing = Tag::findByName($name);
        if ($existing && self::has($conversation->id, $existing->id)) {
            return $existing;
        }
        if (self::linkQuery()->where('conversation_id', $conversation->id)->count() >= $max) {
            throw new TagException($full);
        }

        \Eventy::action(self::HOOK_BEFORE_LOCK, $conversation);

        return \DB::transaction(function () use ($conversation, $name, $user, $max, $full) {
            // Lock the conversation row first: every attach to this
            // conversation waits here, so the limit check and the insert
            // happen as one step. Locking reads below see the latest rows.
            \App\Conversation::where('id', $conversation->id)->lockForUpdate()->first(['id']);
            $linked = self::linkQuery()->where('conversation_id', $conversation->id)->lockForUpdate()->pluck('tag_id')->all();
            $linked = array_map('intval', $linked);

            $tag = Tag::findByName($name);
            if ($tag && in_array((int) $tag->id, $linked, true)) {
                return $tag;
            }
            if (count($linked) >= $max) {
                // Rolls back a tag created in this transaction too.
                throw new TagException($full);
            }
            $tag = $tag ?: self::findOrCreate($name);

            \Eventy::action(self::HOOK_BEFORE_LINK_INSERT, $conversation, $tag);
            $inserted = self::insertLink([
                'conversation_id' => $conversation->id,
                'tag_id' => $tag->id,
                'user_id' => $user ? $user->id : null,
                'created_at' => now(),
            ]);
            if ($inserted) {
                self::addLineItem($conversation, $user, self::ACTION_TAG_ADDED, $tag->name);
            }
            return $tag;
        });
    }

    /**
     * Insert one link row. Returns false, without an exception, when the
     * same link already exists (for example added by a concurrent request).
     */
    protected static function insertLink(array $row)
    {
        try {
            \DB::transaction(function () use ($row) {
                self::linkQuery()->insert($row);
            });
            return true;
        } catch (\Illuminate\Database\QueryException $e) {
            if (self::has($row['conversation_id'], $row['tag_id'])) {
                return false;
            }
            throw $e;
        }
    }

    /** Untag a conversation. Returns true if the tag was there. */
    public static function detach($conversation, Tag $tag, $user = null)
    {
        $deleted = self::linkQuery()
            ->where('conversation_id', $conversation->id)
            ->where('tag_id', $tag->id)
            ->delete();
        if ($deleted) {
            self::addLineItem($conversation, $user, self::ACTION_TAG_REMOVED, $tag->name);
        }
        return (bool) $deleted;
    }

    public static function has($conversation_id, $tag_id)
    {
        return self::linkQuery()->where('conversation_id', $conversation_id)->where('tag_id', $tag_id)->exists();
    }

    /** Rename a tag. Changing only the case is allowed; taking another tag's name is not. */
    public static function rename(Tag $tag, $name)
    {
        $name = self::validName($name);
        $other = Tag::findByName($name);
        if ($other && $other->id != $tag->id) {
            throw new TagException(__('A tag named ":name" already exists. Merge the two tags instead.', ['name' => $other->name]));
        }
        $tag->name = $name;
        $tag->name_key = Tag::key($name);
        $tag->save();
        return $tag;
    }

    public static function setColor(Tag $tag, $color)
    {
        $tag->color = self::validColor($color);
        $tag->save();
        return $tag;
    }

    /**
     * Merge $from into $into: every conversation tagged $from ends up tagged
     * $into, and $from is deleted. Returns the number of conversations that
     * gained $into.
     */
    public static function merge(Tag $from, Tag $into)
    {
        if ($from->id == $into->id) {
            throw new TagException(__('Cannot merge a tag into itself.'));
        }
        return \DB::transaction(function () use ($from, $into) {
            $already = self::linkQuery()->where('tag_id', $into->id)->pluck('conversation_id')->all();
            $rows = self::linkQuery()->where('tag_id', $from->id)->whereNotIn('conversation_id', $already)->get();
            $moved = 0;
            foreach ($rows as $row) {
                $moved += (int) self::insertLink([
                    'conversation_id' => $row->conversation_id,
                    'tag_id' => $into->id,
                    'user_id' => $row->user_id,
                    'created_at' => $row->created_at,
                ]);
            }
            self::linkQuery()->where('tag_id', $from->id)->delete();
            $from->delete();
            return $moved;
        });
    }

    /** Delete a tag and remove it from every conversation. */
    public static function delete(Tag $tag)
    {
        \DB::transaction(function () use ($tag) {
            self::linkQuery()->where('tag_id', $tag->id)->delete();
            $tag->delete();
        });
    }

    /** Tags of one conversation, by name. */
    public static function tagsFor($conversation_id)
    {
        return self::tagsForMany([$conversation_id])[$conversation_id] ?? collect();
    }

    /** conversation_id => collection of Tag, for many conversations in one query. */
    public static function tagsForMany($conversation_ids)
    {
        $ids = array_values(array_unique(array_map('intval', is_array($conversation_ids) ? $conversation_ids : collect($conversation_ids)->all())));
        $map = [];
        if (!$ids) {
            return $map;
        }
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = Tag::join(self::LINK_TABLE, self::LINK_TABLE . '.tag_id', '=', 'tg_tags.id')
                ->whereIn(self::LINK_TABLE . '.conversation_id', $chunk)
                ->orderBy('tg_tags.name_key')
                ->get(['tg_tags.*', self::LINK_TABLE . '.conversation_id as tg_conversation_id']);
            foreach ($rows as $tag) {
                $cid = (int) $tag->tg_conversation_id;
                unset($tag->tg_conversation_id);
                $map[$cid] = ($map[$cid] ?? collect())->push($tag);
            }
        }
        return $map;
    }

    /** Called from the conversations table hook: load tags for the whole page at once. */
    public static function preload($conversations)
    {
        $ids = [];
        foreach ($conversations as $c) {
            $ids[] = $c->id;
        }
        $map = self::tagsForMany($ids);
        foreach ($ids as $id) {
            self::$preloaded[$id] = $map[$id] ?? collect();
        }
        return $conversations;
    }

    /** Tags for a row of the conversations table, preloaded if possible. */
    public static function tagsForRow($conversation_id)
    {
        if (array_key_exists($conversation_id, self::$preloaded)) {
            return self::$preloaded[$conversation_id];
        }
        return self::tagsFor($conversation_id);
    }

    public static function flushPreloaded()
    {
        self::$preloaded = [];
    }

    /**
     * Tags whose names $user may see. Admins see every tag. Anyone else sees
     * a tag only while it is on at least one conversation they could open:
     * in a mailbox they can view (archived mailboxes excluded, as in core),
     * and, for users who can see only assigned conversations, assigned to
     * them or created by them. No user means no tags.
     */
    public static function visibleTo($user)
    {
        $query = Tag::query();
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isAdmin()) {
            return $query;
        }
        $mailbox_ids = $user->mailboxesIdsCanView();
        if (!$mailbox_ids) {
            return $query->whereRaw('1 = 0');
        }
        $only_user_id = $user->canSeeOnlyAssignedConversations() ? $user->id : null;

        return $query->whereExists(function ($sub) use ($mailbox_ids, $only_user_id) {
            $sub->select(\DB::raw(1))
                ->from(self::LINK_TABLE)
                ->join('conversations', 'conversations.id', '=', self::LINK_TABLE . '.conversation_id')
                ->whereColumn(self::LINK_TABLE . '.tag_id', 'tg_tags.id')
                ->whereIn('conversations.mailbox_id', $mailbox_ids);
            if ($only_user_id) {
                // Same rule as core's ConversationPolicy::checkIsOnlyAssigned.
                $sub->where(function ($q) use ($only_user_id) {
                    $q->where('conversations.user_id', $only_user_id)
                        ->orWhere('conversations.created_by_user_id', $only_user_id);
                });
            }
        });
    }

    /**
     * Autocomplete: tags $user may see whose name starts with $q, then those
     * containing it.
     */
    public static function suggest($q, $user, $limit = 10)
    {
        $key = Tag::key(self::normalize($q));
        if ($key === '') {
            return self::visibleTo($user)->orderBy('name_key')->limit($limit)->get();
        }
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $key);
        $starts = self::visibleTo($user)->where('name_key', 'like', $like . '%')->orderBy('name_key')->limit($limit)->get();
        if ($starts->count() >= $limit) {
            return $starts;
        }
        $contains = self::visibleTo($user)->where('name_key', 'like', '%' . $like . '%')
            ->whereNotIn('id', $starts->pluck('id'))
            ->orderBy('name_key')->limit($limit - $starts->count())->get();
        return $starts->concat($contains)->values();
    }

    /** All tags with their conversation counts, for the manage page. */
    public static function allWithCounts()
    {
        $counts = self::linkQuery()->select('tag_id', \DB::raw('count(*) as n'))->groupBy('tag_id')->pluck('n', 'tag_id');
        return Tag::orderBy('name_key')->get()->each(function ($tag) use ($counts) {
            $tag->conversations_count = (int) ($counts[$tag->id] ?? 0);
        });
    }

    /**
     * Restrict a core search query to conversations with the tag. Core has
     * already limited the query to the mailboxes the user can view.
     */
    public static function applySearchFilter($query, $name)
    {
        $tag = Tag::findByName(self::normalize($name));
        if (!$tag) {
            return $query->whereRaw('1 = 0');
        }
        return $query->whereIn('conversations.id', function ($sub) use ($tag) {
            $sub->select('conversation_id')->from(self::LINK_TABLE)->where('tag_id', $tag->id);
        });
    }

    /** Core merged $second into $first: $first gets $second's tags, up to the limit. */
    public static function onConversationsMerged($first, $second)
    {
        $have = self::linkQuery()->where('conversation_id', $first->id)->pluck('tag_id')->all();
        $room = Tag::MAX_PER_CONVERSATION - count($have);
        $rows = self::linkQuery()->where('conversation_id', $second->id)->whereNotIn('tag_id', $have)->orderBy('created_at')->get();
        foreach ($rows as $row) {
            if ($room-- <= 0) {
                break;
            }
            self::insertLink([
                'conversation_id' => $first->id,
                'tag_id' => $row->tag_id,
                'user_id' => $row->user_id,
                'created_at' => $row->created_at,
            ]);
        }
    }

    public static function forgetConversations($conversation_ids)
    {
        foreach (array_chunk(array_values((array) $conversation_ids), 500) as $chunk) {
            self::linkQuery()->whereIn('conversation_id', $chunk)->delete();
        }
    }

    /**
     * Text for our line items (thread.action_text filter). $escape is true
     * when the result goes into HTML.
     */
    public static function actionText($did_this, $thread, $conversation_number = '', $escape = false)
    {
        if ($thread->type != \App\Thread::TYPE_LINEITEM
            || !in_array((int) $thread->action_type, [self::ACTION_TAG_ADDED, self::ACTION_TAG_REMOVED])
        ) {
            return $did_this;
        }
        $name = (string) $thread->action_data;
        if ($escape) {
            // Escape, and hide ":" so core's ":person" replacement cannot touch the name.
            $tag = '<strong>' . str_replace(':', '&#58;', e($name)) . '</strong>';
        } else {
            // Plain text (text emails).
            $tag = '"' . $name . '"';
        }
        $added = (int) $thread->action_type === self::ACTION_TAG_ADDED;
        if ($conversation_number) {
            $text = $added
                ? __(':person added the tag :tag to conversation #:conversation_number', ['conversation_number' => $conversation_number])
                : __(':person removed the tag :tag from conversation #:conversation_number', ['conversation_number' => $conversation_number]);
        } else {
            $text = $added ? __(':person added the tag :tag') : __(':person removed the tag :tag');
        }
        // Replace after translation so translators cannot break escaping.
        return str_replace(':tag', $tag, $text);
    }

    protected static function addLineItem($conversation, $user, $action, $name)
    {
        $thread = new \App\Thread();
        $thread->conversation_id = $conversation->id;
        $thread->user_id = $conversation->user_id;
        $thread->type = \App\Thread::TYPE_LINEITEM;
        $thread->state = \App\Thread::STATE_PUBLISHED;
        $thread->status = $conversation->status;
        $thread->action_type = $action;
        $thread->action_data = $name;
        $thread->source_via = \App\Thread::PERSON_USER;
        $thread->source_type = \App\Thread::SOURCE_TYPE_WEB;
        $thread->customer_id = $conversation->customer_id;
        $thread->created_by_user_id = $user ? $user->id : null;
        $thread->save();
        return $thread;
    }

    protected static function linkQuery()
    {
        return \DB::table(self::LINK_TABLE);
    }
}

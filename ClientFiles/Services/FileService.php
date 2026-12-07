<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Services;

use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;

class FileService
{
    public static function log(ClientFile $file, $user, $text)
    {
        \DB::table('cf_events')->insert([
            'file_id' => $file->id,
            'user_id' => $user ? $user->id : null,
            'text' => mb_substr($text, 0, 255),
            'created_at' => now(),
        ]);
    }

    /**
     * Link a new customer conversation to the newest open file of the customer,
     * or of their household when they are in one; otherwise open a file whose
     * primary customer is the sender.
     *
     * Only files whose existing conversations are all in the new conversation's
     * mailbox qualify. A file in another mailbox, or with no conversations left,
     * is never joined: the new email opens a file of its own instead, so staff
     * of one mailbox never gain a file that holds another mailbox's mail.
     *
     * The conversation goes to the file's owner only if the owner can open it
     * (core's view rule). Otherwise it stays unassigned and the history says so.
     */
    public static function attach($conversation, $customer)
    {
        if (!$customer || \DB::table('cf_file_conversations')->where('conversation_id', $conversation->id)->exists()) {
            return null;
        }
        $mailbox_id = (int) $conversation->mailbox_id;
        $file = ClientFile::whereIn('customer_id', Households::relatedCustomerIds($customer->id))
            ->whereNull('closed_at')
            ->whereExists(function ($q) {
                $q->from('cf_file_conversations as fc')->join('conversations as c', 'c.id', '=', 'fc.conversation_id')
                    ->whereRaw('fc.file_id = cf_files.id')->select(\DB::raw(1));
            })
            ->whereNotExists(function ($q) use ($mailbox_id) {
                $q->from('cf_file_conversations as fc')->join('conversations as c', 'c.id', '=', 'fc.conversation_id')
                    ->whereRaw('fc.file_id = cf_files.id')->where('c.mailbox_id', '!=', $mailbox_id)->select(\DB::raw(1));
            })
            ->orderBy('id', 'desc')->first();
        $created = false;
        if (!$file) {
            $stage = Stage::first_stage();
            if (!$stage) {
                return null;
            }
            $file = ClientFile::create([
                'customer_id' => $customer->id,
                'label' => date('Y') . ' file',
                'stage_id' => $stage->id,
                'owner_user_id' => null,
                'stage_changed_at' => now(),
            ]);
            self::log($file, null, 'File opened at stage "' . $stage->name . '"');
            Checklist::copyDefaults($file);
            self::link($file, $conversation);
            Assigner::assignForStage($file, $stage);
            $created = true;
        }
        if (!$created) {
            self::link($file, $conversation);
        }
        if ($file->owner_user_id) {
            self::assignToOwner($file, $conversation);
        }
        return $file;
    }

    public static function link(ClientFile $file, $conversation)
    {
        \DB::table('cf_file_conversations')->updateOrInsert(
            ['conversation_id' => $conversation->id], ['file_id' => $file->id]
        );
    }

    /**
     * Assign a conversation. With an acting user this goes through FreeScout's own
     * changeUser(), so the assignee gets the normal notification and the thread
     * shows who assigned it. Without one (a new email arriving) it just sets the user.
     */
    public static function assign($conversation, $user_id, $actor = null)
    {
        $current = $conversation->user_id ?: null;
        if ($current == ($user_id ?: null)) {
            return;
        }
        if ($actor) {
            $conversation->changeUser($user_id ?: -1, $actor);
        } else {
            $conversation->setUser($user_id ?: -1);
            $conversation->save();
        }
    }

    /**
     * Give $conversation to the file's owner (or unassign it when the file has
     * none). A conversation is never handed to someone who cannot open it: if
     * the owner fails core's view rule it is left as it is and the file's
     * history says so. Returns whether it was assigned.
     */
    public static function assignToOwner(ClientFile $file, $conversation, $actor = null)
    {
        $owner_id = $file->owner_user_id ? (int) $file->owner_user_id : null;
        if ($owner_id) {
            $owner = \App\User::find($owner_id);
            if (!self::canView($owner, $conversation)) {
                self::log($file, $actor, 'Conversation #' . $conversation->number . ' not assigned to '
                    . ($owner ? $owner->getFullName() : 'user #' . $owner_id) . ': they cannot open it');
                return false;
            }
        }
        self::assign($conversation, $owner_id, $actor);
        return true;
    }

    /** Every conversation of the file to its owner, skipping (and logging) any the owner cannot open. */
    public static function assignAll(ClientFile $file, $actor = null)
    {
        foreach ($file->conversationIds() as $cid) {
            if ($conv = \App\Conversation::find($cid)) {
                self::assignToOwner($file, $conv, $actor);
            }
        }
    }

    public static function moveStage(ClientFile $file, Stage $stage, $user)
    {
        $from = $file->stage ? $file->stage->name : '?';
        $file->stage_id = $stage->id;
        $file->closed_at = $stage->is_final ? now() : null;
        $file->stage_changed_at = now();
        $file->save();
        self::log($file, $user, 'Stage: ' . $from . ' to ' . $stage->name);
        Assigner::assignForStage($file, $stage, $user);
        self::assignAll($file, $user);
        return $file;
    }

    public static function take(ClientFile $file, $user)
    {
        $file->owner_user_id = $user->id;
        $file->save();
        Assigner::recordAssignment($user->id);
        self::log($file, $user, 'Taken by ' . $user->getFullName());
        self::assignAll($file, $user);
    }

    public static function release(ClientFile $file, $user)
    {
        $file->owner_user_id = null;
        $file->save();
        self::log($file, $user, 'Released to the pool by ' . $user->getFullName());
        self::assignAll($file, $user);
    }

    /** Open a new file for the conversation's customer and move the conversation into it. */
    public static function openNew($conversation, $label, $user)
    {
        $stage = Stage::first_stage();
        $file = ClientFile::create([
            'customer_id' => $conversation->customer_id,
            'label' => ClientFile::cleanLabel($label) ?: (date('Y') . ' file'),
            'stage_id' => $stage->id,
            'owner_user_id' => null,
            'stage_changed_at' => now(),
        ]);
        self::log($file, $user, 'File opened at stage "' . $stage->name . '"');
        Checklist::copyDefaults($file);
        self::link($file, $conversation);
        Assigner::assignForStage($file, $stage, $user);
        self::assignToOwner($file, $conversation, $user);
        return $file;
    }

    /**
     * Conversations are about to be deleted forever: drop their links and note
     * it in each file's history. The file itself stays, even when it ends up
     * with no conversations, so its stage, owner, checklist and history remain.
     */
    public static function forgetConversations($conversation_ids)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $conversation_ids)));
        if (!$ids) {
            return;
        }
        $links = \DB::table('cf_file_conversations')->whereIn('conversation_id', $ids)->get();
        if (!count($links)) {
            return;
        }
        $numbers = \DB::table('conversations')->whereIn('id', $ids)->pluck('number', 'id');
        $user = auth()->user();
        \DB::table('cf_file_conversations')->whereIn('conversation_id', $ids)->delete();
        foreach ($links->groupBy('file_id') as $file_id => $rows) {
            if ($file = ClientFile::find($file_id)) {
                $nums = $rows->map(function ($r) use ($numbers) {
                    return '#' . ($numbers[$r->conversation_id] ?? $r->conversation_id);
                })->implode(', ');
                self::log($file, $user, 'Conversation ' . $nums . ' deleted forever');
            }
        }
    }

    /** Core's view rule for one conversation. $user is a User, an id, or null. */
    public static function canView($user, $conversation)
    {
        if ($user && !($user instanceof \App\User)) {
            $user = \App\User::find($user);
        }
        return $user && $conversation && $user->can('view', $conversation);
    }

    /**
     * Whether $user may see and work on the file: admins always; anyone else
     * only if they can view every existing conversation in it (core's view
     * rule, so "see only assigned" users need every conversation assigned to
     * or created by them). A file with no conversations is admin-only.
     */
    public static function canAccess(ClientFile $file, $user)
    {
        if (!$user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        $ids = $file->conversationIds()->all();
        if (!$ids) {
            return false;
        }
        foreach (\App\Conversation::whereIn('id', $ids)->get() as $conv) {
            if (!$user->can('view', $conv)) {
                return false;
            }
        }
        return true;
    }

    /**
     * SQL condition, with bindings, that is true for a conversation row "c" the
     * non-admin $user can view: a mailbox they can view (archived ones
     * excluded, as core does) and, for "see only assigned" users, assigned to
     * or created by them. The set-based twin of core's ConversationPolicy::view.
     */
    public static function visibleSql($user)
    {
        $mailboxes = array_values(array_map('intval', (array) $user->mailboxesIdsCanView()));
        if (!$mailboxes) {
            return ['0 = 1', []];
        }
        $sql = 'c.mailbox_id in (' . implode(',', array_fill(0, count($mailboxes), '?')) . ')';
        $bindings = $mailboxes;
        if ($user->canSeeOnlyAssignedConversations()) {
            $sql .= ' and (c.user_id = ? or c.created_by_user_id = ?)';
            $bindings[] = (int) $user->id;
            $bindings[] = (int) $user->id;
        }
        return ['(' . $sql . ')', $bindings];
    }

    /**
     * Limit a cf_files query to files canAccess() allows, in one subquery:
     * files with at least one existing conversation and none the user cannot
     * view. Admins are not limited.
     */
    public static function scopeAccessible($query, $user, $column = 'cf_files.id')
    {
        if (!$user) {
            return $query->whereRaw('0 = 1');
        }
        if ($user->isAdmin()) {
            return $query;
        }
        [$sql, $bindings] = self::visibleSql($user);
        return $query->whereIn($column, function ($sub) use ($sql, $bindings) {
            $sub->from('cf_file_conversations as fc')->join('conversations as c', 'c.id', '=', 'fc.conversation_id')
                ->select('fc.file_id')->groupBy('fc.file_id')
                ->havingRaw('sum(case when ' . $sql . ' then 0 else 1 end) = 0', $bindings);
        });
    }

    /** Whether $user can view at least one conversation of the customer (admins: always). */
    public static function canViewCustomer($user, $customer_id)
    {
        if (!$user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        [$sql, $bindings] = self::visibleSql($user);
        return \DB::table('conversations as c')->where('c.customer_id', (int) $customer_id)->whereRaw($sql, $bindings)->exists();
    }

    /** Files a conversation of $customer_id may be moved into: theirs and their household's, that $user may access. */
    public static function pickableFiles($customer_id, $user)
    {
        $q = ClientFile::with('customer')->whereIn('customer_id', Households::relatedCustomerIds($customer_id));
        return self::scopeAccessible($q, $user)->orderBy('id', 'desc')->get();
    }
}

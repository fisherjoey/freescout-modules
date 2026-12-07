<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Services;

use Modules\ClientFiles\Entities\ClientFile;

/**
 * Document checklist per file, "waiting on client", and the reminder draft.
 * Every change is written to the file's history.
 */
class Checklist
{
    const OUTSTANDING = 'outstanding';
    const RECEIVED = 'received';
    const NOT_NEEDED = 'not_needed';

    public static $statuses = [
        self::OUTSTANDING => 'Outstanding',
        self::RECEIVED => 'Received',
        self::NOT_NEEDED => 'Not needed',
    ];

    const MAX_NAME = 150;

    // Default items (admin page)

    public static function defaults()
    {
        return \DB::table('cf_checklist_defaults')->orderBy('position')->orderBy('id')->get();
    }

    /** Replace the default list with $names, in order. Blank names are dropped. */
    public static function saveDefaults(array $names)
    {
        $clean = [];
        foreach ($names as $n) {
            $n = trim((string) $n);
            if ($n !== '' && !in_array($n, $clean, true)) {
                $clean[] = mb_substr($n, 0, self::MAX_NAME);
            }
        }
        \DB::table('cf_checklist_defaults')->delete();
        foreach ($clean as $i => $n) {
            \DB::table('cf_checklist_defaults')->insert([
                'name' => $n, 'position' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return $clean;
    }

    /** Give a newly opened file a copy of the default items. */
    public static function copyDefaults(ClientFile $file)
    {
        if (\DB::table('cf_file_items')->where('file_id', $file->id)->exists()) {
            return;
        }
        foreach (self::defaults() as $i => $d) {
            \DB::table('cf_file_items')->insert([
                'file_id' => $file->id, 'name' => $d->name, 'position' => $i + 1,
                'status' => self::OUTSTANDING, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    // Items on a file

    public static function items(ClientFile $file)
    {
        return \DB::table('cf_file_items')->where('file_id', $file->id)->orderBy('position')->orderBy('id')->get();
    }

    /** [file_id => outstanding count] */
    public static function outstandingCounts(array $file_ids)
    {
        return \DB::table('cf_file_items')->whereIn('file_id', $file_ids ?: [0])->where('status', self::OUTSTANDING)
            ->groupBy('file_id')->select('file_id', \DB::raw('count(*) as n'))->pluck('n', 'file_id');
    }

    public static function outstanding(ClientFile $file)
    {
        return self::items($file)->where('status', self::OUTSTANDING)->values();
    }

    public static function add(ClientFile $file, $name, $user)
    {
        $name = mb_substr(trim((string) $name), 0, self::MAX_NAME);
        if ($name === '') {
            throw new \InvalidArgumentException('Give the item a name.');
        }
        $pos = (int) \DB::table('cf_file_items')->where('file_id', $file->id)->max('position') + 1;
        $id = \DB::table('cf_file_items')->insertGetId([
            'file_id' => $file->id, 'name' => $name, 'position' => $pos, 'status' => self::OUTSTANDING,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        FileService::log($file, $user, 'Checklist: added "' . $name . '"');
        return $id;
    }

    public static function remove(ClientFile $file, $item_id, $user)
    {
        $item = self::item($file, $item_id);
        \DB::table('cf_file_items')->where('id', $item->id)->delete();
        FileService::log($file, $user, 'Checklist: removed "' . $item->name . '"');
    }

    public static function setStatus(ClientFile $file, $item_id, $status, $user)
    {
        if (!isset(self::$statuses[$status])) {
            throw new \InvalidArgumentException('Unknown status.');
        }
        $item = self::item($file, $item_id);
        if ($item->status === $status) {
            return false;
        }
        \DB::table('cf_file_items')->where('id', $item->id)->update([
            'status' => $status, 'status_user_id' => $user ? $user->id : null,
            'status_at' => now(), 'updated_at' => now(),
        ]);
        FileService::log($file, $user, 'Checklist: "' . $item->name . '" ' . strtolower(self::$statuses[$status]));
        return true;
    }

    /** The item, which must belong to $file. */
    protected static function item(ClientFile $file, $item_id)
    {
        $item = \DB::table('cf_file_items')->where('id', (int) $item_id)->where('file_id', $file->id)->first();
        if (!$item) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('No such item on this file.');
        }
        return $item;
    }

    // Waiting on client

    public static function setWaiting(ClientFile $file, $on, $user)
    {
        if ($on) {
            if ($file->waiting_since) {
                return false;
            }
            $file->waiting_since = now();
            $file->save();
            FileService::log($file, $user, 'Waiting on client');
            return true;
        }
        if (!$file->waiting_since) {
            return false;
        }
        $since = $file->waiting_since;
        $days = (int) $since->diffInDays(now());
        $file->waiting_since = null;
        $file->save();
        FileService::log($file, $user, 'No longer waiting on client (waited ' . $days . ' ' . ($days == 1 ? 'day' : 'days')
            . ', since ' . $since->format('M j') . ')');
        return true;
    }

    // Reminder

    /**
     * Reminder body as HTML. Every value is escaped. $first_name may be empty.
     */
    public static function reminderHtml($first_name, $items)
    {
        $greeting = trim((string) $first_name) !== '' ? 'Hi ' . e(trim($first_name)) . ',' : 'Hello,';
        $list = '';
        foreach ($items as $it) {
            $list .= '<li>' . e($it->name) . '</li>';
        }
        return '<p>' . $greeting . '</p>'
            . '<p>Thank you for what you have sent so far. To finish your file we still need:</p>'
            . '<ul>' . $list . '</ul>'
            . '<p>You can reply to this email with the documents attached. If any of these do not apply to you this year, just let us know.</p>'
            . '<p>Thank you</p>';
    }

    /** The same reminder as plain text, for copying. Not escaped: print it with {{ }}. */
    public static function reminderText($first_name, $items)
    {
        $greeting = trim((string) $first_name) !== '' ? 'Hi ' . trim($first_name) . ',' : 'Hello,';
        $lines = [$greeting, '', 'Thank you for what you have sent so far. To finish your file we still need:', ''];
        foreach ($items as $it) {
            $lines[] = '- ' . $it->name;
        }
        $lines[] = '';
        $lines[] = 'You can reply to this email with the documents attached. If any of these do not apply to you this year, just let us know.';
        $lines[] = '';
        $lines[] = 'Thank you';
        return implode("\n", $lines);
    }

    /**
     * Put a reminder listing the outstanding items in a draft reply on the
     * file's newest conversation the user can see. Nothing is sent: the draft
     * is saved the way core saves a reply draft (a draft thread plus the Drafts
     * folder), and the user edits and sends it, or discards it, from the
     * conversation as usual.
     *
     * Returns ['status' => 'draft', 'conversation' => ..., 'thread' => ...] or,
     * when no draft can be made, ['status' => 'text', 'text' => ..., 'reason' => ...].
     */
    public static function draftReminder(ClientFile $file, $user)
    {
        $items = self::outstanding($file);
        if (!count($items)) {
            throw new \InvalidArgumentException('Nothing is outstanding on this file.');
        }
        $conversation = null;
        foreach ($file->conversationIds()->reverse() as $cid) {
            $c = \App\Conversation::find($cid);
            if ($c && $c->state == \App\Conversation::STATE_PUBLISHED && $c->customer_email && $user->can('view', $c)) {
                $conversation = $c;
                break;
            }
        }
        $customer = $conversation ? $conversation->customer : $file->customer;
        $first = $customer ? $customer->getFirstName() : '';
        if (!$conversation) {
            FileService::log($file, $user, 'Reminder text prepared (no conversation to draft on)');
            return ['status' => 'text', 'text' => self::reminderText($first, $items),
                'reason' => 'This file has no conversation you can reply to, so copy the text below into an email.'];
        }

        $thread = new \App\Thread();
        $thread->conversation_id = $conversation->id;
        $thread->user_id = $user->id;
        $thread->type = \App\Thread::TYPE_MESSAGE;
        $thread->state = \App\Thread::STATE_DRAFT;
        $thread->source_via = \App\Thread::PERSON_USER;
        $thread->source_type = \App\Thread::SOURCE_TYPE_WEB;
        $thread->customer_id = $conversation->customer_id;
        $thread->created_by_user_id = $user->id;
        $thread->body = self::reminderHtml($first, $items);
        $thread->setTo($conversation->customer_email);
        $thread->save();

        $conversation->addToFolder(\App\Folder::TYPE_DRAFTS);
        $conversation->mailbox->updateFoldersCounters(\App\Folder::TYPE_DRAFTS);
        event(new \App\Events\UserCreatedThreadDraft($conversation, $thread));

        FileService::log($file, $user, 'Reminder drafted on conversation #' . $conversation->number . ' (not sent)');
        return ['status' => 'draft', 'conversation' => $conversation, 'thread' => $thread];
    }
}

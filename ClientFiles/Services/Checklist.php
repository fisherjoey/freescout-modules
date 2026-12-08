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

    // Templates (return types) and their default items (admin page)

    const MAX_TEMPLATE_NAME = 100;

    public static function templates()
    {
        return \DB::table('cf_checklist_templates')->orderBy('position')->orderBy('id')->get();
    }

    public static function template($id)
    {
        return $id ? \DB::table('cf_checklist_templates')->where('id', (int) $id)->first() : null;
    }

    /** The template new files get. There is always one: if none is marked, the first is. */
    public static function defaultTemplate()
    {
        $t = \DB::table('cf_checklist_templates')->orderBy('is_default', 'desc')->orderBy('position')->orderBy('id')->first();
        if (!$t) {
            $id = \DB::table('cf_checklist_templates')->insertGetId([
                'name' => 'Default', 'is_default' => 1, 'position' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $t = self::template($id);
        }
        return $t;
    }

    /** Items of a template (the default template when none is given). */
    public static function defaults($template = null)
    {
        $template = $template ?: self::defaultTemplate();
        return \DB::table('cf_checklist_defaults')->where('template_id', $template->id)->orderBy('position')->orderBy('id')->get();
    }

    /** Clean a list of item names: trimmed, no blanks, no repeats, capped. */
    public static function cleanNames(array $names)
    {
        $clean = [];
        foreach ($names as $n) {
            $n = mb_substr(trim((string) $n), 0, self::MAX_NAME);
            if ($n !== '' && !in_array($n, $clean, true)) {
                $clean[] = $n;
            }
        }
        return $clean;
    }

    /** Replace a template's items (the default template when none is given) with $names, in order. */
    public static function saveDefaults(array $names, $template = null)
    {
        $template = $template ?: self::defaultTemplate();
        $clean = self::cleanNames($names);
        \DB::table('cf_checklist_defaults')->where('template_id', $template->id)->delete();
        foreach ($clean as $i => $n) {
            \DB::table('cf_checklist_defaults')->insert([
                'name' => $n, 'position' => $i + 1, 'template_id' => $template->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return $clean;
    }

    protected static function cleanTemplateName($name, $except_id = null)
    {
        $name = mb_substr(trim((string) $name), 0, self::MAX_TEMPLATE_NAME);
        if ($name === '') {
            throw new \DomainException('Give the checklist a name.');
        }
        $taken = \DB::table('cf_checklist_templates')->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($except_id, function ($q) use ($except_id) {
                $q->where('id', '!=', (int) $except_id);
            })->exists();
        if ($taken) {
            throw new \DomainException('There is already a checklist called "' . $name . '".');
        }
        return $name;
    }

    /** A new, empty template at the end of the list. */
    public static function createTemplate($name)
    {
        $name = self::cleanTemplateName($name);
        $pos = (int) \DB::table('cf_checklist_templates')->max('position') + 1;
        $id = \DB::table('cf_checklist_templates')->insertGetId([
            'name' => $name, 'is_default' => 0, 'position' => $pos, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return self::template($id);
    }

    public static function renameTemplate($template, $name)
    {
        $name = self::cleanTemplateName($name, $template->id);
        \DB::table('cf_checklist_templates')->where('id', $template->id)->update(['name' => $name, 'updated_at' => now()]);
        return $name;
    }

    /** Make $template the one new files get. Exactly one template is the default. */
    public static function setDefaultTemplate($template)
    {
        \DB::table('cf_checklist_templates')->where('id', '!=', $template->id)->update(['is_default' => 0]);
        \DB::table('cf_checklist_templates')->where('id', $template->id)->update(['is_default' => 1]);
    }

    /**
     * Delete a template and its items. The last one cannot go. Files that use
     * it keep their items and lose their return type. When it was the
     * default, the first remaining template becomes the default.
     */
    public static function deleteTemplate($template)
    {
        if (\DB::table('cf_checklist_templates')->count() <= 1) {
            throw new \DomainException('At least one checklist must exist, so the last one cannot be deleted.');
        }
        $was_default = (int) self::defaultTemplate()->id === (int) $template->id;
        \DB::table('cf_checklist_defaults')->where('template_id', $template->id)->delete();
        \DB::table('cf_files')->where('template_id', $template->id)->update(['template_id' => null]);
        \DB::table('cf_checklist_templates')->where('id', $template->id)->delete();
        if ($was_default) {
            self::setDefaultTemplate(\DB::table('cf_checklist_templates')->orderBy('position')->orderBy('id')->first());
        }
    }

    /** Give a newly opened file the default template's items and that return type. */
    public static function copyDefaults(ClientFile $file)
    {
        if (\DB::table('cf_file_items')->where('file_id', $file->id)->exists()) {
            return;
        }
        $template = self::defaultTemplate();
        \DB::table('cf_files')->where('id', $file->id)->update(['template_id' => $template->id]);
        $file->setRawAttributes(array_merge($file->getAttributes(), ['template_id' => $template->id]), true);
        self::insertItems($file, self::defaults($template), 1);
    }

    protected static function insertItems(ClientFile $file, $names, $from_position)
    {
        $pos = $from_position;
        foreach ($names as $d) {
            \DB::table('cf_file_items')->insert([
                'file_id' => $file->id, 'name' => is_string($d) ? $d : $d->name, 'position' => $pos++,
                'status' => self::OUTSTANDING, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    // Return type

    /**
     * Whether the file's checklist has no work on it: every item outstanding
     * and every item one of its current template's items. A file without a
     * return type counts as untouched only when it has no items.
     */
    public static function isUntouched(ClientFile $file)
    {
        $items = self::items($file);
        if ($items->contains(function ($it) {
            return $it->status !== self::OUTSTANDING;
        })) {
            return false;
        }
        $current = self::template($file->template_id);
        $known = $current ? self::defaults($current)->map(function ($d) {
            return mb_strtolower(trim($d->name));
        })->all() : [];
        foreach ($items as $it) {
            if (!in_array(mb_strtolower(trim($it->name)), $known, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Change the file's return type. An untouched checklist is replaced by the
     * new template's items. A checklist with work on it (any item not
     * outstanding, or items that are not from its template) keeps everything:
     * only the template's missing items are added. Returns
     * ['changed' => bool, 'replaced' => bool, 'added' => [names]].
     */
    public static function setReturnType(ClientFile $file, $template, $user)
    {
        if ((int) $file->template_id === (int) $template->id) {
            return ['changed' => false, 'replaced' => false, 'added' => []];
        }
        return \DB::transaction(function () use ($file, $template, $user) {
            $from = self::template($file->template_id);
            $wanted = self::defaults($template)->pluck('name')->all();
            $untouched = self::isUntouched($file);
            $prefix = 'Return type: ' . ($from ? $from->name : 'not set') . ' to ' . $template->name . '. ';
            if ($untouched) {
                \DB::table('cf_file_items')->where('file_id', $file->id)->delete();
                self::insertItems($file, $wanted, 1);
                $added = $wanted;
                FileService::log($file, $user, $prefix . 'Checklist replaced with its items');
            } else {
                $have = self::items($file)->map(function ($it) {
                    return mb_strtolower(trim($it->name));
                })->all();
                $added = array_values(array_filter($wanted, function ($n) use ($have) {
                    return !in_array(mb_strtolower(trim($n)), $have, true);
                }));
                $pos = (int) \DB::table('cf_file_items')->where('file_id', $file->id)->max('position') + 1;
                self::insertItems($file, $added, $pos);
                FileService::log($file, $user, $prefix . 'The checklist had work on it, so nothing was removed; '
                    . ($added ? 'added ' . implode(', ', $added) : 'nothing needed adding'));
            }
            \DB::table('cf_files')->where('id', $file->id)->update(['template_id' => $template->id]);
            $file->setRawAttributes(array_merge($file->getAttributes(), ['template_id' => $template->id]), true);
            return ['changed' => true, 'replaced' => $untouched, 'added' => $added];
        });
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

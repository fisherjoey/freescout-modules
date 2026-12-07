<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests;

use Modules\SavedReplies\Entities\SavedReply;

abstract class TestCase extends \FreeScoutModules\Harness\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Core caches customer and mailbox lookups forever. Keep that cache in
        // memory so ids reused after migrate:fresh never return stale rows.
        config(['cache.default' => 'array']);
        \Cache::flush();
    }

    /** A customer conversation, saved without firing hooks of other modules. */
    protected function conversation($mailbox, $customer = null)
    {
        $customer = $customer ?: $this->makeCustomer();
        $folder = $mailbox->folders()->where('type', \App\Folder::TYPE_UNASSIGNED)->first();
        $c = new \App\Conversation();
        $c->type = \App\Conversation::TYPE_EMAIL;
        $c->subject = 'Question';
        $c->mailbox_id = $mailbox->id;
        $c->folder_id = $folder->id;
        $c->customer_id = $customer->id;
        $c->customer_email = $customer->getMainEmail();
        $c->status = \App\Conversation::STATUS_ACTIVE;
        $c->state = \App\Conversation::STATE_PUBLISHED;
        $c->source_via = \App\Thread::PERSON_CUSTOMER;
        $c->source_type = \App\Conversation::SOURCE_TYPE_EMAIL;
        $c->save();
        return $c->fresh();
    }

    protected function reply($user, $mailbox = null, $name = 'Thanks', $body = '<p>Thanks for writing.</p>')
    {
        return SavedReply::create([
            'name' => $name,
            'body' => $body,
            'user_id' => $user->id,
            'mailbox_id' => $mailbox ? $mailbox->id : null,
        ]);
    }

    /** Turn on core's "Users are allowed to edit/delete saved replies" for $user. */
    protected function allowEditing($user)
    {
        $user->permissions = [\App\User::PERM_EDIT_SAVED_REPLIES => 1];
        $user->save();
        return $user;
    }

    protected function grant($user, $mailbox)
    {
        $mailbox->users()->attach($user->id);
        return $this;
    }
}

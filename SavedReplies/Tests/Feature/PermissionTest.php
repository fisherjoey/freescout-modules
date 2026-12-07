<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Feature;

use Modules\SavedReplies\Entities\SavedReply;
use Modules\SavedReplies\Tests\TestCase;

class PermissionTest extends TestCase
{
    private function ids($query)
    {
        return $query->pluck('id')->map(function ($i) { return (int) $i; })->sort()->values()->all();
    }

    public function test_personal_reply_is_visible_only_to_its_owner()
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $r = $this->reply($owner);

        $this->assertTrue($r->canView($owner));
        $this->assertFalse($r->canView($other));
        $this->assertSame([$r->id], $this->ids(SavedReply::visibleTo($owner)));
        $this->assertSame([], $this->ids(SavedReply::visibleTo($other)));
    }

    public function test_admin_does_not_see_or_edit_someone_elses_personal_reply()
    {
        $owner = $this->makeUser();
        $admin = $this->makeUser(true);
        $r = $this->reply($owner);

        $this->assertFalse($r->canView($admin));
        $this->assertFalse($r->canEdit($admin));
        $this->assertNotContains($r->id, $this->ids(SavedReply::visibleTo($admin)));
    }

    public function test_only_the_owner_edits_a_personal_reply()
    {
        $owner = $this->makeUser();
        $r = $this->reply($owner);
        $this->assertTrue($r->canEdit($owner));
        $this->assertFalse($r->canEdit($this->makeUser()));
    }

    public function test_shared_reply_is_visible_to_users_with_mailbox_access()
    {
        $mb = $this->makeMailbox();
        $author = $this->makeUser();
        $colleague = $this->allowEditing($this->makeUser());
        $this->grant($author, $mb)->grant($colleague, $mb);
        $r = $this->reply($author, $mb);

        $this->assertTrue($r->canView($colleague));
        $this->assertTrue($r->canEdit($colleague));
        $this->assertSame([$r->id], $this->ids(SavedReply::visibleTo($colleague)));
    }

    public function test_shared_reply_is_hidden_from_users_without_mailbox_access()
    {
        $mb = $this->makeMailbox();
        $author = $this->makeUser();
        $this->grant($author, $mb);
        $outsider = $this->makeUser();
        $r = $this->reply($author, $mb);

        $this->assertFalse($r->canView($outsider));
        $this->assertFalse($r->canEdit($outsider));
        $this->assertSame([], $this->ids(SavedReply::visibleTo($outsider)));
    }

    public function test_author_loses_shared_reply_when_removed_from_the_mailbox()
    {
        $mb = $this->makeMailbox();
        $author = $this->allowEditing($this->makeUser());
        $this->grant($author, $mb);
        $r = $this->reply($author, $mb);
        $mb->users()->detach($author->id);

        $this->assertFalse($r->canEdit($author->fresh()));
        $this->assertSame([], $this->ids(SavedReply::visibleTo($author->fresh())));
    }

    public function test_admin_sees_and_edits_shared_replies_of_every_mailbox()
    {
        $mb = $this->makeMailbox();
        $author = $this->makeUser();
        $this->grant($author, $mb);
        $admin = $this->makeUser(true);
        $r = $this->reply($author, $mb);

        $this->assertTrue($r->canEdit($admin));
        $this->assertContains($r->id, $this->ids(SavedReply::visibleTo($admin)));
    }

    public function test_visible_to_with_a_mailbox_keeps_personal_and_that_mailbox_only()
    {
        $a = $this->makeMailbox();
        $b = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $a)->grant($u, $b);
        $mine = $this->reply($u);
        $inA = $this->reply($u, $a);
        $this->reply($u, $b);

        $this->assertSame([$mine->id, $inA->id], $this->ids(SavedReply::visibleTo($u, $a->id)));
    }

    public function test_visible_to_a_mailbox_without_access_gives_personal_only()
    {
        $mb = $this->makeMailbox();
        $member = $this->makeUser();
        $this->grant($member, $mb);
        $this->reply($member, $mb);
        $u = $this->makeUser();
        $mine = $this->reply($u);

        $this->assertSame([$mine->id], $this->ids(SavedReply::visibleTo($u, $mb->id)));
    }

    public function test_scope_rules()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $this->assertTrue(SavedReply::canUseScope($u, null));
        $this->assertFalse(SavedReply::canUseScope($u, $mb->id));
        $this->grant($u, $mb);
        $this->assertTrue(SavedReply::canUseScope($u, $mb->id));
        $this->assertTrue(SavedReply::canUseScope($this->makeUser(true), $mb->id));
    }
}

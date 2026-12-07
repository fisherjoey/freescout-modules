<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Feature;

use App\User;
use Illuminate\Http\Request;
use Modules\SavedReplies\Entities\SavedReply;
use Modules\SavedReplies\Http\Controllers\SavedRepliesController;
use Modules\SavedReplies\Services\SavedReplyService;
use Modules\SavedReplies\Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Core's "Users are allowed to edit/delete saved replies" permission
 * (Manage > Users > Permissions, User::PERM_EDIT_SAVED_REPLIES) decides who
 * may change shared replies. Personal replies stay with their owner.
 */
class CorePermissionTest extends TestCase
{
    protected function tearDown(): void
    {
        config(['app.user_permissions' => '']);
        parent::tearDown();
    }

    private function allow(User $u, $on = true)
    {
        $u->permissions = [User::PERM_EDIT_SAVED_REPLIES => $on ? 1 : 0];
        $u->save();

        return $u->fresh();
    }

    private function member($mb, $permission = false)
    {
        $u = $this->makeUser();
        $this->grant($u, $mb);

        return $permission ? $this->allow($u) : $u;
    }

    private function ctl()
    {
        return $this->app->make(SavedRepliesController::class);
    }

    private function status(callable $fn)
    {
        try {
            $fn();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return 404;
        }

        return 200;
    }

    public function test_member_without_the_permission_can_use_but_not_change_shared_replies()
    {
        $mb = $this->makeMailbox();
        $author = $this->member($mb, true);
        $u = $this->member($mb);
        $r = $this->reply($author, $mb);

        $this->assertTrue($r->canView($u));
        $this->assertFalse($r->canEdit($u));
        $this->assertFalse($r->canDelete($u));
        $this->assertContains($r->id, SavedReply::visibleTo($u, $mb->id)->pluck('id')->all());
    }

    public function test_member_with_the_permission_can_change_shared_replies()
    {
        $mb = $this->makeMailbox();
        $u = $this->member($mb, true);
        $r = $this->reply($this->makeUser(), $mb);

        $this->assertTrue($r->canEdit($u));
        $this->assertTrue($r->canDelete($u));
    }

    public function test_the_permission_does_not_reach_mailboxes_without_access()
    {
        $mb = $this->makeMailbox();
        $u = $this->allow($this->makeUser());
        $r = $this->reply($this->makeUser(), $mb);

        $this->assertFalse($r->canView($u));
        $this->assertFalse($r->canEdit($u));
        $this->assertFalse($r->canDelete($u));
    }

    public function test_admin_can_always_change_shared_replies()
    {
        $mb = $this->makeMailbox();
        $admin = $this->allow($this->makeUser(true), false);
        $r = $this->reply($this->makeUser(), $mb);

        $this->assertTrue($r->canEdit($admin));
        $this->assertTrue($r->canDelete($admin));
    }

    public function test_owner_keeps_their_personal_replies_without_the_permission()
    {
        $u = $this->makeUser();
        $r = $this->reply($u);

        $this->assertTrue($r->canEdit($u));
        $this->assertTrue($r->canDelete($u));
    }

    public function test_global_permission_from_settings_is_honoured_and_a_user_override_wins()
    {
        $mb = $this->makeMailbox();
        $u = $this->member($mb);
        $r = $this->reply($this->makeUser(), $mb);
        config(['app.user_permissions' => base64_encode(json_encode([User::PERM_EDIT_SAVED_REPLIES]))]);

        $this->assertTrue($r->canEdit($u));

        $u = $this->allow($u, false);
        $this->assertFalse($r->canEdit($u));
    }

    public function test_creating_a_shared_reply_needs_the_permission()
    {
        $mb = $this->makeMailbox();
        $u = $this->member($mb);

        list($errors) = SavedReplyService::validate(['name' => 'n', 'body' => 'x', 'mailbox_id' => (string) $mb->id], $u);
        $this->assertArrayHasKey('mailbox_id', $errors);

        list($errors) = SavedReplyService::validate(['name' => 'n', 'body' => 'x', 'mailbox_id' => ''], $u);
        $this->assertSame([], $errors);

        list($errors) = SavedReplyService::validate(['name' => 'n', 'body' => 'x', 'mailbox_id' => (string) $mb->id], $this->allow($u));
        $this->assertSame([], $errors);
    }

    public function test_a_personal_reply_cannot_be_shared_without_the_permission()
    {
        $mb = $this->makeMailbox();
        $u = $this->member($mb);
        $r = $this->reply($u);
        \Auth::login($u);

        $this->ctl()->update(Request::create('/', 'POST', ['name' => 'x', 'body' => 'x', 'mailbox_id' => $mb->id]), $r->id);

        $this->assertNull($r->fresh()->mailbox_id);
    }

    public function test_controller_refuses_edit_update_and_delete_without_the_permission()
    {
        $mb = $this->makeMailbox();
        $u = $this->member($mb);
        $r = $this->reply($this->makeUser(), $mb, 'Shared');
        \Auth::login($u);

        $this->assertSame(403, $this->status(function () use ($r) { $this->ctl()->edit($r->id); }));
        $this->assertSame(403, $this->status(function () use ($r, $mb) {
            $this->ctl()->update(Request::create('/', 'POST', ['name' => 'Changed', 'body' => 'x', 'mailbox_id' => $mb->id]), $r->id);
        }));
        $this->assertSame(403, $this->status(function () use ($r) { $this->ctl()->destroy(Request::create('/', 'POST'), $r->id); }));
        $this->assertSame('Shared', $r->fresh()->name);
    }

    public function test_controller_allows_edit_update_and_delete_with_the_permission()
    {
        $mb = $this->makeMailbox();
        $u = $this->member($mb, true);
        $r = $this->reply($this->makeUser(), $mb, 'Shared');
        \Auth::login($u);

        $this->ctl()->update(Request::create('/', 'POST', ['name' => 'Changed', 'body' => 'x', 'mailbox_id' => $mb->id]), $r->id);
        $this->assertSame('Changed', $r->fresh()->name);
        $this->ctl()->destroy(Request::create('/', 'POST'), $r->id);
        $this->assertNull(SavedReply::find($r->id));
    }

    public function test_form_offers_only_mailboxes_the_user_may_share_into()
    {
        $mb = $this->makeMailbox();
        $u = $this->member($mb);
        \Auth::login($u);

        $this->assertSame([], $this->ctl()->create(Request::create('/', 'GET'))->getData()['mailboxes']->pluck('id')->all());

        \Auth::logout();
        \Auth::login($this->allow($u));
        $this->assertSame([$mb->id], $this->ctl()->create(Request::create('/', 'GET'))->getData()['mailboxes']->pluck('id')->values()->all());
    }

    public function test_index_shows_manage_buttons_only_for_replies_the_user_may_change()
    {
        $mb = $this->makeMailbox();
        $u = $this->member($mb);
        $shared = $this->reply($this->makeUser(), $mb, 'Team text');
        $mine = $this->reply($u, null, 'My text');
        \Auth::login($u);
        $this->app['session.store']->flush();

        $html = $this->app->make(\Illuminate\Contracts\Http\Kernel::class)
            ->handle(Request::create(route('sr_replies.index', [], false), 'GET'))->getContent();

        $this->assertStringContainsString('Team text', $html);
        $this->assertStringNotContainsString('/' . $shared->id . '/edit', $html);
        $this->assertStringNotContainsString('/' . $shared->id . '/delete', $html);
        $this->assertStringContainsString('/' . $mine->id . '/edit', $html);
        $this->assertStringContainsString('/' . $mine->id . '/delete', $html);
    }
}

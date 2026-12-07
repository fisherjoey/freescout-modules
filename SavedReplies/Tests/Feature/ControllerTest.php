<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Feature;

use Illuminate\Http\Request;
use Modules\SavedReplies\Entities\SavedReply;
use Modules\SavedReplies\Http\Controllers\SavedRepliesController;
use Modules\SavedReplies\Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ControllerTest extends TestCase
{
    private function ctl()
    {
        return $this->app->make(SavedRepliesController::class);
    }

    private function post(array $data = [])
    {
        return Request::create('/', 'POST', $data);
    }

    private function get(array $data = [])
    {
        return Request::create('/', 'GET', $data);
    }

    private function assertHttpError($code, callable $fn)
    {
        try {
            $fn();
        } catch (HttpException $e) {
            $this->assertSame($code, $e->getStatusCode());
            return;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertSame(404, $code);
            return;
        }
        $this->fail("Expected HTTP $code");
    }

    public function test_store_creates_a_personal_reply_owned_by_the_user()
    {
        $u = $this->makeUser();
        \Auth::login($u);
        $this->ctl()->store($this->post(['name' => 'Hi', 'body' => '<p>Hello</p>', 'mailbox_id' => '']));

        $r = SavedReply::where('name', 'Hi')->firstOrFail();
        $this->assertSame((int) $u->id, (int) $r->user_id);
        $this->assertNull($r->mailbox_id);
    }

    public function test_store_refuses_a_shared_reply_for_a_mailbox_without_access()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser());
        $resp = $this->ctl()->store($this->post(['name' => 'Sneaky', 'body' => '<p>x</p>', 'mailbox_id' => $mb->id]));

        $this->assertSame(302, $resp->getStatusCode());
        $this->assertSame(0, SavedReply::where('name', 'Sneaky')->count());
    }

    public function test_store_with_errors_saves_nothing()
    {
        \Auth::login($this->makeUser());
        $this->ctl()->store($this->post(['name' => '', 'body' => '<p>x</p>']));
        $this->assertSame(0, SavedReply::count());
    }

    public function test_member_creates_a_shared_reply()
    {
        $mb = $this->makeMailbox();
        $u = $this->allowEditing($this->makeUser());
        $this->grant($u, $mb);
        \Auth::login($u);
        $this->ctl()->store($this->post(['name' => 'Team', 'body' => '<p>x</p>', 'mailbox_id' => $mb->id]));
        $this->assertSame((int) $mb->id, (int) SavedReply::where('name', 'Team')->value('mailbox_id'));
    }

    public function test_user_cannot_edit_update_or_delete_another_users_personal_reply()
    {
        $r = $this->reply($this->makeUser(), null, 'Private');
        \Auth::login($this->makeUser(true));

        $this->assertHttpError(404, function () use ($r) { $this->ctl()->edit($r->id); });
        $this->assertHttpError(404, function () use ($r) { $this->ctl()->update($this->post(['name' => 'Hacked', 'body' => 'x']), $r->id); });
        $this->assertHttpError(404, function () use ($r) { $this->ctl()->destroy($this->post(), $r->id); });
        $this->assertSame('Private', $r->fresh()->name);
    }

    public function test_owner_updates_and_deletes_a_personal_reply()
    {
        $u = $this->makeUser();
        $r = $this->reply($u);
        \Auth::login($u);

        $this->ctl()->update($this->post(['name' => 'Renamed', 'body' => '<p>New</p>']), $r->id);
        $this->assertSame('Renamed', $r->fresh()->name);
        $this->assertStringContainsString('New', $r->fresh()->body);

        $this->ctl()->destroy($this->post(), $r->id);
        $this->assertNull(SavedReply::find($r->id));
    }

    public function test_mailbox_member_edits_a_colleagues_shared_reply_but_outsider_cannot()
    {
        $mb = $this->makeMailbox();
        $author = $this->makeUser();
        $colleague = $this->allowEditing($this->makeUser());
        $this->grant($author, $mb)->grant($colleague, $mb);
        $r = $this->reply($author, $mb, 'Shared');

        \Auth::login($colleague);
        $this->ctl()->update($this->post(['name' => 'Shared v2', 'body' => 'x', 'mailbox_id' => $mb->id]), $r->id);
        $this->assertSame('Shared v2', $r->fresh()->name);
        $this->assertSame((int) $author->id, (int) $r->fresh()->user_id);
        \Auth::logout();

        \Auth::login($this->makeUser());
        $this->assertHttpError(404, function () use ($r) { $this->ctl()->destroy($this->post(), $r->id); });
        $this->assertNotNull(SavedReply::find($r->id));
    }

    public function test_admin_deletes_a_shared_reply()
    {
        $mb = $this->makeMailbox();
        $author = $this->makeUser();
        $this->grant($author, $mb);
        $r = $this->reply($author, $mb);
        \Auth::login($this->makeUser(true));
        $this->ctl()->destroy($this->post(), $r->id);
        $this->assertNull(SavedReply::find($r->id));
    }

    public function test_cannot_move_a_reply_into_a_mailbox_without_access()
    {
        $u = $this->makeUser();
        $r = $this->reply($u);
        $mb = $this->makeMailbox();
        \Auth::login($u);
        $this->ctl()->update($this->post(['name' => 'x', 'body' => 'x', 'mailbox_id' => $mb->id]), $r->id);
        $this->assertNull($r->fresh()->mailbox_id);
    }

    public function test_picker_lists_personal_and_this_mailbox_only()
    {
        $a = $this->makeMailbox();
        $b = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $a)->grant($u, $b);
        $mine = $this->reply($u, null, 'Mine');
        $inA = $this->reply($u, $a, 'In A');
        $this->reply($u, $b, 'In B');
        $this->reply($this->makeUser(), null, 'Someone else');

        \Auth::login($u);
        $data = $this->ctl()->picker($this->get(['mailbox_id' => $a->id]))->getData(true);

        $names = array_column($data['replies'], 'name');
        sort($names);
        $this->assertSame(['In A', 'Mine'], $names);
    }

    public function test_picker_refuses_a_mailbox_without_access()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser());
        $this->assertHttpError(403, function () use ($mb) { $this->ctl()->picker($this->get(['mailbox_id' => $mb->id])); });
    }

    public function test_render_fills_core_variables_and_escapes_their_values()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser(false, 'Agent');
        $this->grant($u, $mb);
        $customer = $this->makeCustomer();
        // Stored as-is, the way a hostile name could arrive in the database.
        \DB::table('customers')->where('id', $customer->id)->update(['first_name' => '<img src=x onerror=alert(1)>']);
        $customer = $customer->fresh();
        $conv = $this->conversation($mb, $customer);
        $r = $this->reply($u, $mb, 'Greeting', '<p>Hi {%customer.firstName%}, I am {%user.firstName%}. Ref #{%conversation.number%}</p>');

        \Auth::login($u);
        $html = $this->ctl()->render($this->get(['conversation_id' => $conv->id]), $r->id)->getData(true)['html'];

        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('I am Agent.', $html);
        $this->assertStringContainsString('Ref #' . $conv->number, $html);
    }

    public function test_render_leaves_unknown_variables_untouched()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $mb);
        $conv = $this->conversation($mb);
        $r = $this->reply($u, null, 'x', '<p>{%made.up%}</p>');
        \Auth::login($u);
        $html = $this->ctl()->render($this->get(['conversation_id' => $conv->id]), $r->id)->getData(true)['html'];
        $this->assertStringContainsString('{%made.up%}', $html);
    }

    public function test_render_refuses_a_conversation_the_user_cannot_view()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $conv = $this->conversation($mb);
        $r = $this->reply($u);
        \Auth::login($u);
        $this->assertHttpError(403, function () use ($r, $conv) { $this->ctl()->render($this->get(['conversation_id' => $conv->id]), $r->id); });
    }

    public function test_render_refuses_a_shared_reply_from_another_mailbox()
    {
        $a = $this->makeMailbox();
        $b = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $a)->grant($u, $b);
        $r = $this->reply($u, $b);
        $conv = $this->conversation($a);
        \Auth::login($u);
        $this->assertHttpError(403, function () use ($r, $conv) { $this->ctl()->render($this->get(['conversation_id' => $conv->id]), $r->id); });
    }

    public function test_render_refuses_someone_elses_personal_reply()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $mb);
        $conv = $this->conversation($mb);
        $r = $this->reply($this->makeUser(), null, 'Theirs', '<p>secret</p>');
        \Auth::login($u);
        $this->assertHttpError(403, function () use ($r, $conv) { $this->ctl()->render($this->get(['conversation_id' => $conv->id]), $r->id); });
    }

    public function test_render_for_a_new_conversation_uses_mailbox_and_user_variables()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser(false, 'Dana');
        $this->grant($u, $mb);
        $r = $this->reply($u, $mb, 'x', '<p>{%user.firstName%} at {%mailbox.name%}</p>');
        \Auth::login($u);
        $html = $this->ctl()->render($this->get(['mailbox_id' => $mb->id]), $r->id)->getData(true)['html'];
        $this->assertStringContainsString('Dana at ' . $mb->name, $html);

        \Auth::logout();
        \Auth::login($this->makeUser());
        $this->assertHttpError(403, function () use ($r, $mb) { $this->ctl()->render($this->get(['mailbox_id' => $mb->id]), $r->id); });
    }

    public function test_create_form_offers_only_accessible_mailboxes()
    {
        $in = $this->makeMailbox();
        $out = $this->makeMailbox();
        $u = $this->allowEditing($this->makeUser());
        $this->grant($u, $in);
        \Auth::login($u);
        $mailboxes = $this->ctl()->create($this->get())->getData()['mailboxes'];
        $ids = $mailboxes->pluck('id')->all();
        $this->assertContains($in->id, $ids);
        $this->assertNotContains($out->id, $ids);
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Tests\Feature;

use Illuminate\Http\Request;
use Modules\Tags\Http\Controllers\TagsController;
use Modules\Tags\Services\TagService;
use Modules\Tags\Tests\TestCase;

/**
 * Non-admins only see the names of tags that are on a conversation they
 * could open. Admins see every tag.
 */
class VisibilityTest extends TestCase
{
    private $boxA;
    private $boxB;
    private $convA;
    private $convB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boxA = $this->makeMailbox();
        $this->boxB = $this->makeMailbox();
        $this->convA = $this->conversation('in A', $this->boxA);
        $this->convB = $this->conversation('in B', $this->boxB);
        TagService::attach($this->convA, 'Alpha client');
        TagService::attach($this->convB, 'Bravo client');
        TagService::attach($this->convA, 'Both boxes');
        TagService::attach($this->convB, 'Both boxes');
        // On no conversation at all.
        TagService::findOrCreate('Orphan client');
    }

    private function suggestNames($user, $q = '')
    {
        \Auth::login($user);
        $res = $this->app->make(TagsController::class)->suggest(Request::create('/tags/suggest', 'GET', ['q' => $q]));
        \Auth::logout();
        return array_column($res->getData(true)['tags'], 'name');
    }

    private function datalistHtml($user)
    {
        \Auth::login($user);
        ob_start();
        \Eventy::action('search.display_filters', [], [], \App\Conversation::SEARCH_MODE_CONV);
        $html = ob_get_clean();
        \Auth::logout();
        return $html;
    }

    private function member($mailbox)
    {
        $u = $this->makeUser(false);
        $mailbox->users()->attach($u->id);
        return $u;
    }

    private function restricted($mailbox)
    {
        $u = $this->member($mailbox);
        $u->permissions = [\App\User::PERM_ONLY_ASSIGNED_TICKETS => 1];
        $u->save();
        $this->assertTrue($u->canSeeOnlyAssignedConversations());
        return $u;
    }

    public function test_member_suggestions_only_cover_their_mailboxes()
    {
        $this->assertSame(['Alpha client', 'Both boxes'], $this->suggestNames($this->member($this->boxA)));
        $this->assertSame(['Both boxes', 'Bravo client'], $this->suggestNames($this->member($this->boxB)));
        $this->assertSame([], $this->suggestNames($this->member($this->boxA), 'bravo'));
        $this->assertSame([], $this->suggestNames($this->member($this->boxA), 'orphan'));
    }

    public function test_user_without_mailboxes_gets_no_suggestions()
    {
        $this->assertSame([], $this->suggestNames($this->makeUser(false)));
        $this->assertSame([], $this->suggestNames($this->makeUser(false), 'client'));
    }

    public function test_admin_sees_every_tag_including_unused_ones()
    {
        $this->assertSame(['Alpha client', 'Both boxes', 'Bravo client', 'Orphan client'], $this->suggestNames($this->makeUser(true)));
        $html = $this->datalistHtml($this->makeUser(true));
        foreach (['Alpha client', 'Bravo client', 'Orphan client'] as $name) {
            $this->assertStringContainsString('value="' . $name . '"', $html);
        }
    }

    public function test_only_assigned_user_sees_tags_of_their_own_conversations()
    {
        $user = $this->restricted($this->boxA);
        $mine = $this->conversation('assigned to me', $this->boxA);
        $mine->user_id = $user->id;
        $mine->save();
        TagService::attach($mine, 'Mine');
        $created = $this->conversation('created by me', $this->boxA);
        $created->created_by_user_id = $user->id;
        $created->save();
        TagService::attach($created, 'Started by me');

        // convA is unassigned, so its tags stay hidden.
        $this->assertSame(['Mine', 'Started by me'], $this->suggestNames($user));
        $html = $this->datalistHtml($user);
        $this->assertStringContainsString('value="Mine"', $html);
        $this->assertStringNotContainsString('Alpha client', $html);
    }

    public function test_search_datalist_is_scoped_like_suggestions()
    {
        $html = $this->datalistHtml($this->member($this->boxA));
        $this->assertStringContainsString('value="Alpha client"', $html);
        $this->assertStringContainsString('value="Both boxes"', $html);
        $this->assertStringNotContainsString('Bravo client', $html);
        $this->assertStringNotContainsString('Orphan client', $html);

        $html = $this->datalistHtml($this->makeUser(false));
        $this->assertStringContainsString('data-filter="tag"', $html);
        $this->assertStringNotContainsString('<option', $html);
    }

    public function test_archived_mailbox_tags_are_hidden_from_members()
    {
        $user = $this->member($this->boxB);
        $this->boxB->setMetaParam(\App\Mailbox::META_STATE, \App\Mailbox::STATE_ARCHIVED);
        $this->boxB->save();
        $this->assertSame([], $this->suggestNames($user));
    }

    public function test_attaching_a_name_used_elsewhere_looks_like_creating_a_new_one()
    {
        $user = $this->member($this->boxA);
        \Auth::login($user);
        $ctl = $this->app->make(TagsController::class);

        $existing = $ctl->add(Request::create('/', 'POST', ['name' => 'Bravo client']), $this->convA->id);
        $fresh = $ctl->add(Request::create('/', 'POST', ['name' => 'Charlie client']), $this->convA->id);

        $this->assertSame(200, $existing->getStatusCode());
        $this->assertSame($fresh->getStatusCode(), $existing->getStatusCode());
        $e = $existing->getData(true);
        $f = $fresh->getData(true);
        $this->assertSame(array_keys($f), array_keys($e));
        $this->assertSame(array_keys($f['tag']), array_keys($e['tag']));
        $this->assertSame('ok', $e['status']);
        $this->assertContains('Bravo client', $this->tagNames($this->convA));
        $this->assertContains('Charlie client', $this->tagNames($this->convA));
        // One line item each, written the same way.
        $this->assertSame(['Alpha client', 'Both boxes', 'Bravo client', 'Charlie client'], $this->lineItems($this->convA)->pluck('action_data')->sort()->values()->all());
    }

    public function test_remove_does_not_reveal_whether_a_tag_id_exists()
    {
        $user = $this->member($this->boxA);
        \Auth::login($user);
        $ctl = $this->app->make(TagsController::class);
        $bravo = \Modules\Tags\Entities\Tag::findByName('Bravo client');

        $a = $ctl->remove(Request::create('/', 'POST', ['tag_id' => $bravo->id]), $this->convA->id);
        $b = $ctl->remove(Request::create('/', 'POST', ['tag_id' => 999999]), $this->convA->id);
        $this->assertSame(200, $a->getStatusCode());
        $this->assertSame($a->getStatusCode(), $b->getStatusCode());
        $this->assertSame($a->getData(true), $b->getData(true));
        $this->assertSame(['Both boxes', 'Bravo client'], $this->tagNames($this->convB));
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Tests\Feature;

use Illuminate\Http\Request;
use Modules\Tags\Providers\TagsServiceProvider;
use Modules\Tags\Services\TagService;
use Modules\Tags\Tests\TestCase;

class SearchTest extends TestCase
{
    /** Run core's own search query, with our hooks applied, and return conversation ids. */
    private function search($user, array $filters, $q = '')
    {
        $filters = \Eventy::filter('search.filters', $filters, \App\Conversation::SEARCH_MODE_CONV, null);
        return \App\Conversation::search($q, $filters, $user)->get()->pluck('id')->sort()->values()->all();
    }

    public function test_tag_appears_in_the_conversation_filters_list_only()
    {
        $conv = \Eventy::filter('search.filters_list', \App\Conversation::$search_filters, \App\Conversation::SEARCH_MODE_CONV, [], '');
        $cust = \Eventy::filter('search.filters_list', \App\Customer::$search_filters, \App\Conversation::SEARCH_MODE_CUSTOMERS, [], '');
        $this->assertContains('tag', $conv);
        $this->assertNotContains('tag', $cust);
    }

    public function test_filter_by_tag_case_insensitive()
    {
        $admin = $this->makeUser(true);
        $mb = $this->makeMailbox();
        $a = $this->conversation('a', $mb);
        $b = $this->conversation('b', $mb);
        $this->conversation('c', $mb);
        TagService::attach($a, 'Review');
        TagService::attach($b, 'review');

        $this->assertSame([$a->id, $b->id], $this->search($admin, ['tag' => 'REVIEW', 'mailbox' => $mb->id]));
    }

    public function test_unknown_tag_finds_nothing()
    {
        $admin = $this->makeUser(true);
        $mb = $this->makeMailbox();
        TagService::attach($this->conversation('a', $mb), 'x');
        $this->assertSame([], $this->search($admin, ['tag' => 'nope', 'mailbox' => $mb->id]));
    }

    public function test_tag_combines_with_core_filters_and_query()
    {
        $admin = $this->makeUser(true);
        $mb = $this->makeMailbox();
        $match = $this->conversation('invoice overdue', $mb);
        $wrongSubject = $this->conversation('hello', $mb);
        $untagged = $this->conversation('invoice again', $mb);
        TagService::attach($match, 'billing');
        TagService::attach($wrongSubject, 'billing');

        $this->assertSame([$match->id], $this->search($admin, ['tag' => 'billing', 'mailbox' => $mb->id, 'subject' => 'invoice']));
        $this->assertSame([$match->id], $this->search($admin, ['tag' => 'billing', 'mailbox' => $mb->id], 'invoice'));
        $this->assertNotContains($untagged->id, $this->search($admin, ['tag' => 'billing', 'mailbox' => $mb->id]));
    }

    public function test_tag_search_respects_mailbox_access()
    {
        $mine = $this->conversation('mine');
        $theirs = $this->conversation('theirs');
        TagService::attach($mine, 'shared tag');
        TagService::attach($theirs, 'shared tag');
        $user = $this->memberOf($mine);

        $this->assertSame([$mine->id], $this->search($user, ['tag' => 'shared tag']));
        // Asking for the other mailbox explicitly does not get around it.
        $this->assertSame([$mine->id], $this->search($user, ['tag' => 'shared tag', 'mailbox' => $theirs->mailbox_id]));
    }

    public function test_blank_or_non_string_tag_filter_is_dropped()
    {
        $this->assertSame(['status' => [1]], TagsServiceProvider::cleanSearchFilters(['tag' => '   ', 'status' => [1]]));
        $this->assertSame([], TagsServiceProvider::cleanSearchFilters(['tag' => ['a', 'b']]));
        $this->assertSame(['tag' => 'a b'], TagsServiceProvider::cleanSearchFilters(['tag' => '  a   b ']));
    }

    public function test_search_page_through_core_controller()
    {
        $user = $this->makeUser(false);
        $mb = $this->makeMailbox();
        $mb->users()->attach($user->id);
        $hit = $this->conversation('tagged one', $mb);
        $this->conversation('plain one', $mb);
        TagService::attach($hit, 'Follow-up');
        \Auth::login($user);

        $request = Request::create('/search', 'GET', ['f' => ['tag' => 'follow-up']]);
        $this->bindRequest($request, 'conversations.search');
        $view = $this->app->make(\App\Http\Controllers\ConversationsController::class)->search($request);
        $data = $view->getData();

        $this->assertSame([$hit->id], collect($data['conversations']->items())->pluck('id')->all());
        $this->assertSame('follow-up', $data['filters']['tag']);
        $this->assertContains('tag', $data['filters_list']);
        $html = $view->render();
        $this->assertStringContainsString('data-filter="tag"', $html);
        $this->assertStringContainsString('name="f[tag]" value="follow-up"', $html);
    }
}

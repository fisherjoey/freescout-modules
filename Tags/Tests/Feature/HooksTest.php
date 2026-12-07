<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Tests\Feature;

use Modules\Tags\Entities\Tag;
use Modules\Tags\Providers\TagsServiceProvider;
use Modules\Tags\Services\TagService;
use Modules\Tags\Tests\TestCase;

class HooksTest extends TestCase
{
    private function action($name, ...$args)
    {
        ob_start();
        \Eventy::action($name, ...$args);
        return ob_get_clean();
    }

    public function test_conversation_block_shows_chips_with_search_links()
    {
        $c = $this->conversation();
        \Auth::login($this->memberOf($c));
        $tag = TagService::attach($c, 'Needs ID');
        TagService::setColor($tag, 'green');

        $html = TagsServiceProvider::conversationBlock($c);

        $this->assertStringContainsString('tg-bar', $html);
        $this->assertStringContainsString('>Needs ID</a>', $html);
        $this->assertStringContainsString('background-color: ' . Tag::$colors['green'], $html);
        $this->assertStringContainsString('f%5Btag%5D=Needs+ID', $html);
        $this->assertStringContainsString('data-tag-id="' . $tag->id . '"', $html);
        $this->assertStringContainsString('class="tg-input"', $html);
    }

    public function test_inline_scripts_carry_the_csp_nonce()
    {
        // Core sends a CSP with a per-request nonce; scripts without it never run.
        $c = $this->conversation();
        \Auth::login($this->makeUser(true));
        $html = TagsServiceProvider::conversationBlock($c);
        $this->assertStringContainsString('<script nonce="' . \Helper::cspNonce() . '">', $html);
    }

    public function test_conversation_block_escapes_tag_names()
    {
        $c = $this->conversation();
        \Auth::login($this->makeUser(true));
        TagService::attach($c, '"><img src=x onerror=alert(1)>');

        $html = TagsServiceProvider::conversationBlock($c);

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function test_conversation_block_is_empty_for_someone_who_cannot_view()
    {
        $c = $this->conversation();
        TagService::attach($c, 'secret');
        \Auth::login($this->makeUser(false));

        $this->assertSame('', TagsServiceProvider::conversationBlock($c));
    }

    public function test_add_box_is_hidden_at_the_limit()
    {
        $c = $this->conversation();
        \Auth::login($this->makeUser(true));
        for ($i = 1; $i <= Tag::MAX_PER_CONVERSATION; $i++) {
            TagService::attach($c, 't' . $i);
        }
        $html = TagsServiceProvider::conversationBlock($c);
        $this->assertStringNotContainsString('class="tg-input"', $html);
        $this->assertStringContainsString('Tag limit reached', $html);
    }

    public function test_table_rows_show_preloaded_chips_escaped()
    {
        $a = $this->conversation();
        $b = $this->conversation();
        TagService::attach($a, '<b>bold</b>');

        $returned = \Eventy::filter('conversations_table.preload_table_data', collect([$a, $b]));
        $this->assertCount(2, $returned);

        $html = $this->action('conversations_table.before_subject', $a);
        $this->assertStringContainsString('fs-tag', $html);
        $this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>bold', $html);
        // Rows sit inside the conversation's link, so no nested links.
        $this->assertStringNotContainsString('<a ', $html);

        $this->assertSame('', $this->action('conversations_table.before_subject', $b));
    }

    public function test_table_preload_uses_one_query_for_the_page()
    {
        $convs = collect([$this->conversation(), $this->conversation(), $this->conversation()]);
        foreach ($convs as $c) {
            TagService::attach($c, 'bulk');
        }
        \DB::enableQueryLog();
        \DB::flushQueryLog();
        TagService::preload($convs);
        foreach ($convs as $c) {
            TagsServiceProvider::rowChips($c);
        }
        $count = count(\DB::getQueryLog());
        \DB::disableQueryLog();
        $this->assertSame(1, $count);
    }

    public function test_full_conversations_table_renders_tags()
    {
        $c = $this->conversation('Table subject');
        \Auth::login($this->makeUser(true));
        TagService::attach($c, 'In table');

        $page = new \Illuminate\Pagination\LengthAwarePaginator(collect([$c->fresh()]), 1, 50);
        $html = view('conversations/conversations_table', [
            'conversations' => $page,
            'params' => ['no_checkboxes' => 1],
        ])->render();

        $this->assertMatchesRegularExpression('/In table<\/span><\/span>Table subject/', $html);
    }

    public function test_manage_menu_item_only_for_admins()
    {
        \Auth::login($this->makeUser(false));
        $this->assertSame('', TagsServiceProvider::manageMenuItem());
        \Auth::logout();
        \Auth::login($this->makeUser(true));
        $this->assertStringContainsString(route('tags.manage'), TagsServiceProvider::manageMenuItem());
    }

    public function test_search_filter_box_escapes_values()
    {
        TagService::findOrCreate('"><script>x</script>');
        $html = $this->action('search.display_filters', ['tag' => '"><script>y</script>'], [], \App\Conversation::SEARCH_MODE_CONV);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('data-filter="tag"', $html);
        $this->assertSame('', trim($this->action('search.display_filters', [], [], \App\Conversation::SEARCH_MODE_CUSTOMERS)));
    }
}

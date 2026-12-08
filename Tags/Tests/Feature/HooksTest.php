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
        // Chips use the light palette entry for the colour (dark text on a tint).
        $this->assertStringContainsString('background-color: ' . Tag::$chip['green']['bg'], $html);
        $this->assertStringContainsString('color: ' . Tag::$chip['green']['text'], $html);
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

    public function test_stylesheet_is_printed_once_with_the_nonce_for_signed_in_users_only()
    {
        $this->assertSame('', TagsServiceProvider::styles());
        \Auth::login($this->makeUser(false));
        $this->assertStringContainsString(TagsServiceProvider::styles(), $this->action('layout.head'));
        $html = TagsServiceProvider::styles();
        $this->assertSame(1, substr_count($html, '<style nonce="' . \Helper::cspNonce() . '">'));
        $this->assertStringContainsString('.tg-chip', $html);
    }

    public function test_chip_styles_come_only_from_the_palette()
    {
        foreach (array_merge([''], array_keys(Tag::$colors)) as $key) {
            $this->assertMatchesRegularExpression('/^background-color: #[0-9a-f]{6}; border-color: #[0-9a-f]{6}; color: #[0-9a-f]{6};$/', Tag::chipStyleFor($key));
        }
        // Anything else falls back to grey, never echoes the value.
        $this->assertSame(Tag::chipStyleFor(''), Tag::chipStyleFor('red;background:url(x)'));
        $this->assertSame(Tag::chipStyleFor(''), Tag::chipStyleFor(null));
        $this->assertCount(count(Tag::$colors) + 1, Tag::chipStylesByHex());
    }

    public function test_conversation_block_has_an_accessible_combobox_and_remove_buttons()
    {
        $c = $this->conversation();
        \Auth::login($this->memberOf($c));
        TagService::attach($c, 'Box <b>');

        $html = TagsServiceProvider::conversationBlock($c);

        // A real button with a name for screen readers, not a bare link.
        $this->assertStringContainsString('<button type="button" class="tg-remove"', $html);
        $this->assertStringContainsString('aria-label="Remove tag Box &lt;b&gt;"', $html);
        // No native datalist; the script builds its own list.
        $this->assertStringNotContainsString('<datalist', $html);
        $this->assertStringNotContainsString(' list="', $html);
        $this->assertStringContainsString("setAttribute('role', 'combobox')", $html);
        // Options are built as text, never as HTML.
        $this->assertStringNotContainsString('innerHTML', $html);
        $this->assertStringContainsString('textContent = t.name', $html);
    }

    public function test_tag_count_hint_appears_near_the_limit()
    {
        $c = $this->conversation();
        \Auth::login($this->makeUser(true));
        for ($i = 1; $i <= Tag::MAX_PER_CONVERSATION - 3; $i++) {
            TagService::attach($c, 'n' . $i);
        }
        $html = TagsServiceProvider::conversationBlock($c);
        $this->assertStringContainsString((Tag::MAX_PER_CONVERSATION - 3) . ' of ' . Tag::MAX_PER_CONVERSATION . ' tags', $html);
        $this->assertStringContainsString('class="tg-input"', $html);
    }

    public function test_search_filter_script_carries_the_nonce_and_keeps_names_out_of_html()
    {
        \Auth::login($this->makeUser(true));
        TagService::findOrCreate('</script><b>x');
        $html = $this->action('search.display_filters', [], [], \App\Conversation::SEARCH_MODE_CONV);
        $this->assertStringContainsString('<script nonce="' . \Helper::cspNonce() . '">', $html);
        $this->assertStringNotContainsString('</script><b>', $html);
        $this->assertStringContainsString('value="&lt;/script&gt;&lt;b&gt;x"', $html);
        // The datalist is data for the script only, not tied to the input.
        $this->assertStringNotContainsString('list="tg-search-tags"', $html);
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

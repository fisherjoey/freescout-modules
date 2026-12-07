<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Tests\Feature;

use Modules\Mentions\Services\MentionParser as P;
use Modules\Mentions\Tests\TestCase;

class ParserTest extends TestCase
{
    private function names()
    {
        return function ($id) {
            return [2 => 'Abby Test', 7 => 'Zed <b>Bold</b>'][$id] ?? null;
        };
    }

    public function test_extracts_ids_from_editor_markers_and_canonical_anchors()
    {
        $html = '<p>hi <span data-mention-id="2">@A</span> and <a href="#mention-7">@Z</a></p>';
        $this->assertSame([2, 7], P::extractIds($html));
    }

    public function test_duplicate_mentions_are_returned_once_in_order()
    {
        $html = '<a href="#mention-7">x</a><span data-mention-id="2">y</span><span data-mention-id="7">z</span>';
        $this->assertSame([7, 2], P::extractIds($html));
    }

    public function test_escaped_lookalike_text_is_not_a_mention()
    {
        $html = '<p>&lt;span data-mention-id="2"&gt;@Abby&lt;/span&gt; and &lt;a href="#mention-3"&gt;</p> @Abby Test';
        $this->assertSame([], P::extractIds($html));
    }

    public function test_other_links_and_attributes_are_not_mentions()
    {
        $html = '<a href="https://example.test/#mention-2">x</a><a href="#mention">y</a>'
            . '<div data-mention-id="2">div</div><span data-mentionid="3">s</span><a title="#mention-4" href="#top">t</a>';
        $this->assertSame([], P::extractIds($html));
    }

    public function test_malformed_ids_are_not_extracted()
    {
        foreach (['0', '-1', '2x', '02', ' ', 'abc', '99999999999'] as $bad) {
            $this->assertSame([], P::extractIds('<span data-mention-id="' . $bad . '">@x</span>'), $bad);
            $this->assertSame([], P::extractIds('<a href="#mention-' . $bad . '">@x</a>'), $bad);
        }
    }

    public function test_normalize_uses_the_server_name_and_drops_client_markup()
    {
        $html = '<p>Hi <span data-mention-id="2" onclick="steal()">@CEO<img src=x onerror=alert(1)></span>!</p>';
        $out = P::normalize($html, $this->names());

        $this->assertSame('<p>Hi <a href="#mention-2">@Abby Test</a>!</p>', $out);
    }

    public function test_normalize_escapes_names()
    {
        $out = P::normalize('<span data-mention-id="7">@x</span>', $this->names());
        $this->assertSame('<a href="#mention-7">@Zed &lt;b&gt;Bold&lt;/b&gt;</a>', $out);
    }

    public function test_normalize_turns_refused_markers_into_plain_text()
    {
        $out = P::normalize('<p><span data-mention-id="5" class="fs-mention">@Nobody</span> ok</p>', $this->names());
        $this->assertSame('<p>@Nobody ok</p>', $out);
        $this->assertSame([], P::extractIds($out));
    }

    public function test_strip_removes_every_marker_and_keeps_the_text()
    {
        $html = '<p>Thanks <a href="#mention-2">@Abby Test</a> <span data-mention-id="7" title="Zed">@Zed</span></p>';
        $out = P::strip($html);

        $this->assertSame('<p>Thanks @Abby Test @Zed</p>', $out);
        $this->assertStringNotContainsString('mention', $out);
    }

    public function test_bodies_without_markers_are_returned_untouched()
    {
        $html = "<div>Unclosed <b>tags</div></div><p>and a word mention here &amp; there</p>";
        $this->assertSame($html, P::normalize($html, $this->names()));
        $this->assertSame($html, P::strip($html));
    }

    public function test_content_after_stray_closing_tags_is_kept()
    {
        $html = 'first<div>x</div></div><p>after <span data-mention-id="2">@A</span></p>';
        $out = P::normalize($html, $this->names());

        $this->assertStringContainsString('first', $out);
        $this->assertStringContainsString('<p>after <a href="#mention-2">@Abby Test</a></p>', $out);
    }

    public function test_nested_markers_collapse_to_the_outer_one()
    {
        $html = '<span data-mention-id="2">@A <span data-mention-id="7">@Z</span></span>';
        $this->assertSame([2], P::extractIds($html));
        $this->assertSame('<a href="#mention-2">@Abby Test</a>', P::normalize($html, $this->names()));
    }

    public function test_render_escapes_the_visible_text()
    {
        $out = P::render('<p><a href="#mention-2">@&lt;script&gt;alert(1)&lt;/script&gt;</a></p>');

        $this->assertSame('<p><span class="fs-mention" data-mention-id="2">@&lt;script&gt;alert(1)&lt;/script&gt;</span></p>', $out);
    }

    public function test_render_leaves_ordinary_links_alone()
    {
        $html = '<p><a href="https://example.test/">link</a></p>';
        $this->assertSame($html, P::render($html));
    }
}

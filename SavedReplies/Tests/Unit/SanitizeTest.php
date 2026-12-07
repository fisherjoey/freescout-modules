<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Unit;

use Modules\SavedReplies\Services\SavedReplyService as S;
use Modules\SavedReplies\Tests\TestCase;

class SanitizeTest extends TestCase
{
    public function test_script_tags_are_removed()
    {
        $out = S::sanitize('<p>Hi</p><script>alert(1)</script>');
        $this->assertStringNotContainsStringIgnoringCase('<script', $out);
        $this->assertStringNotContainsString('alert(1)', $out);
        $this->assertStringContainsString('Hi', $out);
    }

    public function test_event_handler_attributes_are_removed()
    {
        $out = S::sanitize('<p onclick="steal()">x</p><img src="https://example.test/a.png" onerror="steal()">');
        $this->assertStringNotContainsString('onclick', $out);
        $this->assertStringNotContainsString('onerror', $out);
        $this->assertStringNotContainsString('steal', $out);
    }

    public function test_javascript_links_are_removed()
    {
        $out = S::sanitize('<a href="javascript:steal()">click</a>');
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $out);
        $this->assertStringContainsString('click', $out);
    }

    public function test_iframes_forms_and_inputs_are_removed()
    {
        $out = S::sanitize('<iframe src="https://evil.test"></iframe><form action="x"><input name="bcc[]" value="a@b.c"></form><style>body{}</style>ok');
        foreach (['<iframe', '<form', '<input', '<style'] as $tag) {
            $this->assertStringNotContainsStringIgnoringCase($tag, $out);
        }
        $this->assertStringContainsString('ok', $out);
    }

    public function test_editor_formatting_is_kept()
    {
        $in = '<p><b>Bold</b> <i>it</i> <u>u</u></p><ul><li>one</li></ul><a href="https://example.test/x">link</a>';
        $out = S::sanitize($in);
        $this->assertStringContainsString('<b>Bold</b>', $out);
        $this->assertStringContainsString('<li>one</li>', $out);
        $this->assertStringContainsString('href="https://example.test/x"', $out);
    }

    public function test_variables_survive_sanitizing_in_text_and_links()
    {
        $out = S::sanitize('<p>Hi {%customer.firstName%}</p><a href="https://example.test/?n={%conversation.number%}">x</a>');
        $this->assertStringContainsString('Hi {%customer.firstName%}', $out);
        $this->assertStringContainsString('n={%conversation.number%}', $out);
    }

    public function test_blank_detection()
    {
        $this->assertTrue(S::isBlank(''));
        $this->assertTrue(S::isBlank('<div><br></div>'));
        $this->assertTrue(S::isBlank("<p>&nbsp; \n</p>"));
        $this->assertFalse(S::isBlank('<p>x</p>'));
        $this->assertFalse(S::isBlank('<img src="https://example.test/a.png">'));
    }

    public function test_preview_is_plain_text_and_shortened()
    {
        $this->assertSame('Hello there friend', S::preview('<p>Hello</p><p><b>there</b><br>friend</p>'));
        $this->assertSame('abcde...', S::preview('<p>abcdefgh</p>', 5));
        $this->assertSame('<b>', S::preview('&lt;b&gt;'));
    }
}

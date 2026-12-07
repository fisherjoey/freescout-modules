<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Feature;

use Modules\SavedReplies\Entities\SavedReply;
use Modules\SavedReplies\Providers\SavedRepliesServiceProvider as P;
use Modules\SavedReplies\Tests\TestCase;

class HooksTest extends TestCase
{
    private function action($name, ...$args)
    {
        ob_start();
        \Eventy::action($name, ...$args);
        return ob_get_clean();
    }

    public function test_manage_menu_links_to_the_manage_page()
    {
        \Auth::login($this->makeUser());
        $html = $this->action('menu.manage.append');
        $this->assertStringContainsString('href="' . route('sr_replies.index') . '"', $html);
        $this->assertStringContainsString('Saved Replies', $html);
    }

    public function test_manage_menu_is_shown_to_plain_users()
    {
        \Auth::login($this->makeUser());
        $this->assertTrue(\Eventy::filter('menu.manage.can_view', false));
    }

    public function test_nothing_is_output_when_signed_out()
    {
        $this->assertSame('', P::menuItemHtml());
        $this->assertSame('', P::editorScript());
        $this->assertFalse(\Eventy::filter('menu.manage.can_view', false));
    }

    public function test_javascript_hook_adds_the_editor_button_and_picker()
    {
        \Auth::login($this->makeUser());
        $js = $this->action('javascript', '');
        $this->assertStringContainsString("fs_conv_editor_buttons.sr_replies", $js);
        $this->assertStringContainsString("fsAddFilter('conversation.editor_toolbar'", $js);
        $this->assertStringContainsString(json_encode(route('sr_replies.picker')), $js);
        $this->assertStringContainsString("editor.pasteHTML", $js);
    }

    public function test_editor_script_has_no_script_tags_and_escapes_strings_for_js()
    {
        \Auth::login($this->makeUser());
        $js = P::editorScript();
        // It is printed inside core's own <script> block.
        $this->assertStringNotContainsStringIgnoringCase('<script', $js);
        $this->assertStringNotContainsStringIgnoringCase('</script', $js);
        // Names are put in the DOM with .text(), never as HTML.
        $this->assertStringContainsString('.text(item.name)', $js);
        $this->assertStringNotContainsString('.html(item', $js);
    }

    public function test_deleting_a_user_removes_their_personal_replies_only()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $mb);
        $personal = $this->reply($u);
        $shared = $this->reply($u, $mb);
        $keep = $this->reply($this->makeUser());

        \Eventy::action('user.deleted', $u, $this->makeUser(true));

        $this->assertNull(SavedReply::find($personal->id));
        $this->assertNotNull(SavedReply::find($shared->id));
        $this->assertNotNull(SavedReply::find($keep->id));
    }

    public function test_deleting_a_mailbox_removes_its_shared_replies()
    {
        $mb = $this->makeMailbox();
        $other = $this->makeMailbox();
        $u = $this->makeUser(true);
        $gone = $this->reply($u, $mb);
        $keep = $this->reply($u, $other);

        \Eventy::action('mailbox.deleted', $mb);

        $this->assertNull(SavedReply::find($gone->id));
        $this->assertNotNull(SavedReply::find($keep->id));
    }
}

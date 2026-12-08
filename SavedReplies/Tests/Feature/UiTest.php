<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Feature;

use Illuminate\Http\Request;
use Modules\SavedReplies\Providers\SavedRepliesServiceProvider as P;
use Modules\SavedReplies\Tests\TestCase;

/** Markup of the manage list, the form and the editor picker. */
class UiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['session.store']->flush();
    }

    private function get($path)
    {
        $prefix = trim(\Helper::getSubdirectory(), '/');
        $url = '/' . ($prefix !== '' ? $prefix . '/' : '') . ltrim($path, '/');
        return $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($url, 'GET'))->getContent();
    }

    public function test_stylesheet_carries_the_nonce_and_only_for_signed_in_users()
    {
        $this->assertSame('', P::styles());
        \Auth::login($this->makeUser());
        $css = P::styles();
        $this->assertStringStartsWith('<style nonce="' . \Helper::cspNonce() . '">', trim(preg_replace('/\{\{--.*?--\}\}/s', '', $css)));
        $this->assertStringContainsString('.sr-picker', $css);
    }

    public function test_empty_list_shows_a_create_button()
    {
        \Auth::login($this->makeUser());
        $html = $this->get('/sr/saved-replies');
        $this->assertStringContainsString('No saved replies yet', $html);
        $this->assertStringContainsString('href="' . route('sr_replies.create') . '"', $html);
        $this->assertStringNotContainsString('id="sr-table"', $html);
    }

    public function test_list_shows_scope_badges_view_only_and_no_browser_dialogs()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $mb);
        $this->reply($u, null, 'Mine "quoted"');
        $team = $this->reply($this->makeUser(), $mb, 'Team');
        \Auth::login($u);

        $html = $this->get('/sr/saved-replies');

        $this->assertStringContainsString('sr-badge-personal', $html);
        $this->assertStringContainsString('sr-badge-shared', $html);
        $this->assertStringContainsString('Everyone in ' . e($mb->name), $html);
        // The user may not change the shared reply: a plain label, no delete URL.
        $this->assertStringContainsString('View only', $html);
        $this->assertStringNotContainsString('/' . $team->id . '/delete', $html);
        // Names reach attributes escaped.
        $this->assertStringContainsString('data-name="Mine &quot;quoted&quot;"', $html);
        // Delete asks in a page dialog, not window.confirm().
        $this->assertStringContainsString('id="sr-delete-modal"', $html);
        $this->assertStringNotContainsString('window.confirm', $html);
        $this->assertStringNotContainsString('confirm(', $html);
    }

    public function test_form_preview_data_is_json_escaped_and_built_as_text()
    {
        $u = $this->makeUser();
        $u->first_name = '</script><b>';
        $u->save();
        \Auth::login($u);

        $html = $this->get('/sr/saved-replies/create');

        $this->assertStringNotContainsString('</script><b>', $html);
        $this->assertStringContainsString('Alex Martin', $html);
        $this->assertStringContainsString('"user.firstName":"\\u003C\\/script\\u003E\\u003Cb\\u003E"', $html);
        // Variables are filled in as text nodes; the preview copies through an allow-list.
        $this->assertStringContainsString('document.createTextNode(v', $html);
        $this->assertStringContainsString('ALLOWED[n.tagName]', $html);
        $this->assertStringNotContainsString('innerHTML', $html);
        $this->assertStringContainsString('class="sr-var" data-var="customer.firstName"', $html);
        // Core's insert-variable select is replaced by the labelled menu.
        $this->assertStringNotContainsString('insertVar: true', $html);
    }

    public function test_editor_picker_uses_page_messages_not_alert_and_supports_the_keyboard()
    {
        \Auth::login($this->makeUser());
        $js = P::editorScript();
        $this->assertStringNotContainsString('alert(', $js);
        $this->assertStringContainsString("role=\"listbox\"", $js);
        $this->assertStringContainsString('aria-activedescendant', $js);
        $this->assertStringContainsString('e.which === 40', $js);
        $this->assertStringContainsString('.text(item.preview)', $js);
        $this->assertStringContainsString(json_encode(route('sr_replies.create')), $js);
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Tests\Feature;

use Modules\Mentions\Services\MentionService;
use Modules\Mentions\Tests\TestCase;

/** The page script values, the Notifications row and the editor script. */
class UiTest extends TestCase
{
    private function pageScript()
    {
        ob_start();
        \Eventy::action('javascript');
        return ob_get_clean();
    }

    public function test_page_script_values_only_for_signed_in_users_and_safe_inside_a_script()
    {
        $this->assertStringNotContainsString('fs_mentions_', $this->pageScript());

        \Auth::login($this->makeUser(false));
        $js = $this->pageScript();
        $this->assertStringContainsString('var fs_mentions_users_url = ', $js);
        $this->assertStringContainsString('var fs_mentions_limit = ' . (int) config('mentions.autocomplete_limit', 10) . ';', $js);
        $this->assertStringContainsString('var fs_mentions_text = {', $js);
        $this->assertStringContainsString('No matching colleague', $js);
        // Printed inside core's script block: no tags of its own.
        $this->assertStringNotContainsStringIgnoringCase('<script', $js);
        $this->assertStringNotContainsStringIgnoringCase('</script', $js);
    }

    public function test_notifications_row_is_labelled_and_has_no_dash_characters()
    {
        $u = $this->makeUser();
        $vars = ['person' => '', 'subscriptions' => $u->subscriptions()->select('medium', 'event')->get(), 'mobile_available' => false, 'subscriptions_formname' => 'subscriptions'];
        $html = view('mentions::partials.subscription_row', $vars)->render();

        $this->assertStringContainsString('aria-labelledby="fs-mention-subs-label"', $html);
        $this->assertStringContainsString('Not available for mentions', $html);
        $this->assertStringNotContainsString('&ndash;', $html);
        $this->assertStringNotContainsString("\u{2013}", $html);
        $this->assertStringNotContainsString("\u{2014}", $html);
        $this->assertStringContainsString('value="' . MentionService::EVENT_MENTIONED . '"', $html);
    }

    public function test_notifications_row_escapes_the_person_name()
    {
        $u = $this->makeUser();
        $vars = ['person' => '<b>Ann</b>', 'subscriptions' => $u->subscriptions()->select('medium', 'event')->get(), 'mobile_available' => false, 'subscriptions_formname' => 'subscriptions'];
        $html = view('mentions::partials.subscription_row', $vars)->render();
        $this->assertStringContainsString('&lt;b&gt;Ann&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Ann', $html);
    }

    public function test_editor_script_builds_rows_as_text_and_keeps_its_guards()
    {
        $js = file_get_contents(__DIR__ . '/../../Public/js/mentions.js');
        // Names go into the list as text.
        $this->assertStringContainsString(".text(user.name)", $js);
        $this->assertStringNotContainsString('.html(', $js);
        $this->assertStringNotContainsString('innerHTML', $js);
        // Notes only, never replies or forwards.
        $this->assertStringContainsString('isNote()', $js);
        $this->assertStringContainsString('conv-forward-block', $js);
        // The "no match" row and Escape/blur handling.
        $this->assertStringContainsString("text('none')", $js);
        $this->assertStringContainsString('e.keyCode === 27', $js);
        $this->assertStringContainsString("'blur', '.note-editable'", $js);
        // No browser dialogs.
        $this->assertDoesNotMatchRegularExpression('/\b(alert|confirm|prompt)\(/', $js);
    }

    public function test_stylesheet_draws_mentions_as_pills()
    {
        $css = file_get_contents(__DIR__ . '/../../Public/css/mentions.css');
        $this->assertMatchesRegularExpression('/\.fs-mention,[^{]*\{[^}]*border-radius: 10px/s', $css);
    }
}

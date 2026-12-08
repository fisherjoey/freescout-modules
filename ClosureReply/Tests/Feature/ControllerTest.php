<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClosureReply\Entities\ClosurePeriod;
use Modules\ClosureReply\Entities\Setting;
use Modules\ClosureReply\Hooks;
use Modules\ClosureReply\Http\Controllers\ClosureReplyController;
use Modules\ClosureReply\Services\Settings;
use Modules\ClosureReply\Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ControllerTest extends TestCase
{
    private function ctl()
    {
        return $this->app->make(ClosureReplyController::class);
    }

    private function post(array $data)
    {
        return Request::create('/', 'POST', $data);
    }

    private function assertForbidden(callable $fn)
    {
        try {
            $fn();
            $this->fail('A non-admin got through');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    private function memberOf($mailbox)
    {
        $u = $this->makeUser(false);
        $mailbox->users()->attach($u->id);
        return $u;
    }

    private function render(array $data)
    {
        return view('closurereply::partials.form', $data)->render();
    }

    public function test_settings_page_is_admin_only()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->memberOf($mb));
        $this->assertForbidden(function () use ($mb) {
            $this->ctl()->settings($mb->id);
        });
    }

    public function test_saving_is_admin_only()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->memberOf($mb));
        $this->assertForbidden(function () use ($mb) {
            $this->ctl()->save($this->post($this->input()), $mb->id);
        });
        $this->assertNull(Setting::find($mb->id));
    }

    public function test_preview_is_admin_only()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->memberOf($mb));
        $this->assertForbidden(function () use ($mb) {
            $this->ctl()->preview($this->post($this->input(['preview_at' => '2026-12-28T11:00'])), $mb->id);
        });
    }

    public function test_guests_are_refused()
    {
        $mb = $this->makeMailbox();
        $this->assertForbidden(function () use ($mb) {
            $this->ctl()->save($this->post($this->input()), $mb->id);
        });
    }

    public function test_admin_saves_and_sees_the_next_ten_changes()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $this->clockAt('2026-12-21 09:00');

        $res = $this->ctl()->save($this->post($this->input()), $mb->id);
        $this->assertSame(302, $res->getStatusCode());
        $this->assertTrue(Setting::find($mb->id)->enabled);
        $this->assertSame(1, ClosurePeriod::where('mailbox_id', $mb->id)->count());

        $data = $this->ctl()->settings($mb->id)->getData();
        $t = $data['transitions'];
        $this->assertCount(10, $t);
        // Mon Dec 21 opens 10:00 ... Wed Dec 23 closes 16:00, then the break.
        $this->assertTrue($t[0]['open']);
        $this->assertStringStartsWith('2026-12-21 10:00', $t[0]['at']);
        $this->assertStringStartsWith('2026-12-23 16:00', $t[5]['at']);
        $this->assertStringStartsWith('2027-01-06 10:00', $t[6]['at']);
        $this->assertSame('America/Edmonton', $data['timezone']);
        $this->assertNull($data['preview']);
    }

    public function test_preview_renders_the_unsaved_form_at_a_chosen_time()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $view = $this->ctl()->preview($this->post($this->input(['preview_at' => '2026-12-28T11:00'])), $mb->id);
        $p = $view->getData()['preview'];

        $this->assertTrue($p['closed']);
        $this->assertSame('Wednesday, January 6, 2027 at 10:00 AM', $p['reopen']);
        $this->assertSame('Closed until Wednesday, January 6, 2027 at 10:00 AM', $p['subject']);
        $this->assertStringContainsString('Hi Alex, ' . e($mb->name) . ' is closed for Winter break.', $p['body']);
        $this->assertNull(Setting::find($mb->id), 'preview never saves');
        // Transitions are counted from the preview time.
        $this->assertStringStartsWith('2027-01-06 10:00', $view->getData()['transitions'][0]['at']);

        $html = $this->render($view->getData());
        $this->assertStringContainsString('id="cr-preview-subject">Closed until Wednesday, January 6, 2027 at 10:00 AM<', $html);
    }

    public function test_preview_while_open_and_with_a_bad_date()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $open = $this->ctl()->preview($this->post($this->input(['preview_at' => '2026-12-22T11:00'])), $mb->id)->getData();
        $this->assertFalse($open['preview']['closed']);

        $bad = $this->ctl()->preview($this->post($this->input(['preview_at' => '2026-02-30T11:00'])), $mb->id)->getData();
        $this->assertNull($bad['preview']);
        $this->assertSame(['Preview: enter a valid date and time.'], $bad['cr_errors']);

        $invalid = $this->ctl()->preview($this->post($this->input(['preview_at' => '2026-12-28T11:00', 'subject' => '{nope}'])), $mb->id)->getData();
        $this->assertNull($invalid['preview']);
        $this->assertStringContainsString('Unknown variable {nope}', $invalid['cr_errors'][0]);
    }

    public function test_rejected_input_comes_back_escaped()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $evil = '"><script>alert(1)</script>';
        $input = $this->input(['closures' => [['start' => '2026-12-24', 'end' => '2026-12-01', 'label' => $evil]], 'subject' => $evil . '{x}']);
        $this->ctl()->save($this->post($input), $mb->id);
        $this->assertNull(Setting::find($mb->id));
        $this->assertTrue(session('errors')->has('closurereply'));

        // As after the redirect: errors and old input in the session.
        session()->put('_old_input', $input);
        app('request')->setLaravelSession(app('session')->driver());
        $data = $this->ctl()->settings($mb->id)->getData();
        $this->assertSame($evil, $data['form']['closures'][0]['label']);
        $html = $this->render($data);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('Closure 1: the end date is before the start date.', $html);
        session()->forget(['_old_input', 'errors']);
    }

    public function test_stored_label_and_body_cannot_inject_markup_into_the_page()
    {
        $mb = $this->configure($this->makeMailbox());
        \DB::table('cr_closures')->where('mailbox_id', $mb->id)->update(['label' => '</textarea><script>alert(2)</script>']);
        \DB::table('cr_settings')->where('mailbox_id', $mb->id)->update(['body' => '<p>x</p></textarea><script>alert(3)</script>']);
        \Auth::login($this->makeUser(true));
        $html = $this->render($this->ctl()->settings($mb->id)->getData());
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        $this->assertStringNotContainsString('<script>alert(3)', $html);
        $this->assertStringContainsString('&lt;/textarea&gt;&lt;script&gt;alert(3)', $html);
    }

    public function test_invalid_time_zone_is_shown_on_the_page()
    {
        $mb = $this->configure($this->makeMailbox());
        \Auth::login($this->makeUser(true));
        config(['app.timezone' => 'Mars/Olympus']);
        $data = $this->ctl()->settings($mb->id)->getData();
        $this->assertFalse($data['timezone_valid']);
        $this->assertSame([], $data['transitions']);
        $html = $this->render($data);
        $this->assertStringContainsString('id="cr-tz-error"', $html);

        $p = $this->ctl()->preview($this->post($this->input(['preview_at' => '2026-12-28T11:00'])), $mb->id)->getData();
        $this->assertStringContainsString('time zone', $p['cr_errors'][0]);
    }

    public function test_core_auto_reply_note_and_nothing_scheduled_note()
    {
        $mb = $this->enableCoreAutoReply($this->configure($this->makeMailbox(), ['closures' => [], 'hours_enabled' => '']));
        \Auth::login($this->makeUser(true));
        $data = $this->ctl()->settings($mb->id)->getData();
        $this->assertTrue($data['core_auto_reply']);
        $this->assertTrue($data['nothing_scheduled']);
        $html = $this->render($data);
        $this->assertStringContainsString('the closed notice replaces it', $html);
        $this->assertStringContainsString('id="cr-nothing"', $html);
    }

    public function test_settings_menu_link_is_shown_to_admins_only()
    {
        $mb = $this->makeMailbox();
        $capture = function () use ($mb) {
            ob_start();
            Hooks::settingsMenu($mb);
            return ob_get_clean();
        };
        \Auth::login($this->memberOf($mb));
        $this->assertSame('', $capture());
        \Auth::login($this->makeUser(true));
        $this->assertStringContainsString('/mailbox/' . $mb->id . '/closure-reply', $capture());
    }

    public function test_unknown_mailbox_is_a_404()
    {
        \Auth::login($this->makeUser(true));
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->ctl()->settings(987654);
    }

    public function test_parse_local_is_strict()
    {
        $tz = new \DateTimeZone(self::TZ);
        $this->assertSame($this->ts('2026-12-28 11:00'), ClosureReplyController::parseLocal('2026-12-28T11:00', $tz));
        $this->assertSame($this->ts('2026-12-28 11:00'), ClosureReplyController::parseLocal('2026-12-28 11:00', $tz));
        foreach (['', '2026-12-28', '2026-13-01T10:00', '2026-12-28T25:00', '1999-01-01T10:00', 'tomorrow'] as $bad) {
            $this->assertNull(ClosureReplyController::parseLocal($bad, $tz), $bad);
        }
    }

    public function test_page_markup_nonce_side_timeline_and_escaping()
    {
        $mb = $this->configure($this->makeMailbox(), ['closures' => [
            ['start' => '2026-12-24', 'end' => '2027-01-05', 'label' => '<b>Break</b>'],
            ['start' => '2026-01-01', 'end' => '2026-01-02', 'label' => 'Long gone'],
        ]]);
        \Auth::login($this->makeUser(true));
        $this->clockAt('2026-12-21 09:00');
        $data = $this->ctl()->settings($mb->id)->getData();
        $this->assertSame('2026-12-21', $data['today']);
        $this->assertSame('Mon, Dec 21, 2026', $data['transitions'][0]['day']);
        $this->assertSame('10:00 AM', $data['transitions'][0]['time']);
        $html = $this->render($data);
        $nonce = \Helper::cspNonceAttr();
        $this->assertStringContainsString('<style ' . $nonce . '>' . "\n.cr {", $html);
        $this->assertStringContainsString('<script ' . $nonce . '>', $html);
        $this->assertSame(1, substr_count($html, '<script'), 'one inline script');
        $this->assertSame(1, substr_count($html, '<style'), 'one inline style');
        // Side timeline: the coming closure, escaped, with its length and start; past ones counted.
        $this->assertStringNotContainsString('<b>Break</b>', $html);
        $this->assertStringContainsString('<span class="cr-up-label">&lt;b&gt;Break&lt;/b&gt;</span>', $html);
        $this->assertStringContainsString('13 days', $html);
        $this->assertStringContainsString('Starts in 3 days', $html);
        $this->assertStringContainsString('1 past closure is not shown.', $html);
        // Rows added in the browser come from an inert template, not a copy of a filled row.
        $this->assertStringContainsString('<template id="cr-row-template">', $html);
        $this->assertStringContainsString('aria-label="Remove closure 1"', $html);
    }
}

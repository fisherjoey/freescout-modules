<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Tests\Feature;

use Illuminate\Http\Request;
use Modules\TicketNumber\Entities\MailboxSetting;
use Modules\TicketNumber\Hooks;
use Modules\TicketNumber\Http\Controllers\TicketNumberController;
use Modules\TicketNumber\Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ControllerTest extends TestCase
{
    private function ctl()
    {
        return $this->app->make(TicketNumberController::class);
    }

    private function post(array $data)
    {
        return Request::create('/', 'POST', $data);
    }

    public function test_settings_page_is_admin_only()
    {
        $mb = $this->makeMailbox();
        $user = $this->makeUser(false);
        $mb->users()->attach($user->id);
        \Auth::login($user);
        try {
            $this->ctl()->settings($mb->id);
            $this->fail('A non-admin opened the settings page');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_saving_is_admin_only()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(false));
        try {
            $this->ctl()->save($this->post(['format' => 'X-{number}', 'next_number' => '900']), $mb->id);
            $this->fail('A non-admin saved settings');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertNull(MailboxSetting::find($mb->id));
    }

    public function test_admin_saves_and_sees_a_preview()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $this->clockAt('2026-12-07 12:00:00');

        $res = $this->ctl()->save($this->post(['format' => '{YYYY}-{number:5}', 'next_number' => '40', 'customer_subject' => '1']), $mb->id);
        $this->assertSame(302, $res->getStatusCode());
        $s = MailboxSetting::find($mb->id);
        $this->assertSame('{YYYY}-{number:5}', $s->format);
        $this->assertSame(40, $s->next_number);
        $this->assertTrue($s->customer_subject);
        $this->assertFalse($s->match_subject, 'unchecked box saves as off');

        $view = $this->ctl()->settings($mb->id);
        $this->assertSame('2026-00040', $view->getData()['preview']);
        $this->assertSame(40, $view->getData()['next_number']);
    }

    public function test_admin_cannot_lower_the_next_number_through_the_form()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $this->ctl()->save($this->post(['format' => 'CC-{number}', 'next_number' => '300']), $mb->id);
        $this->ctl()->save($this->post(['format' => 'CC-{number}', 'next_number' => '7']), $mb->id);

        $this->assertSame(300, MailboxSetting::find($mb->id)->next_number);
        $this->assertTrue(session('errors')->has('ticketnumber'));
    }

    public function test_settings_page_renders_and_escapes_rejected_input()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $evil = '"><script>alert(1)</script>{number}';
        $this->ctl()->save($this->post(['format' => $evil]), $mb->id);
        $this->assertNull(MailboxSetting::find($mb->id));

        // Simulate the redirect: old input is flashed to the session.
        session()->put('_old_input', ['format' => $evil]);
        app('request')->setLaravelSession(app('session')->driver());
        // The form partial is the page body; the surrounding layout needs a
        // routed request, which these controller-level tests do not have.
        $data = $this->ctl()->settings($mb->id)->getData();
        $html = view('ticketnumber::partials.form', $data + ['errors' => new \Illuminate\Support\ViewErrorBag()])->render();
        $this->assertStringContainsString('name="format"', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)', $html);
    }

    public function test_settings_menu_link_is_shown_to_admins_only()
    {
        $mb = $this->makeMailbox();
        $capture = function () use ($mb) {
            ob_start();
            Hooks::settingsMenu($mb);
            return ob_get_clean();
        };

        \Auth::login($this->makeUser(false));
        $this->assertSame('', $capture());
        \Auth::login($this->makeUser(true));
        $this->assertStringContainsString('/mailbox/' . $mb->id . '/ticket-numbers', $capture());
    }

    public function test_unknown_mailbox_is_a_404()
    {
        \Auth::login($this->makeUser(true));
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->ctl()->settings(987654);
    }

    public function test_settings_form_live_preview_data_and_nonce()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, 'TAX-{YYYY}-{number:4}', ['match_subject' => 0]);
        \Auth::login($this->makeUser(true));
        $data = $this->ctl()->settings($mb->id)->getData();
        $this->assertSame(['YYYY', 'YY', 'MM'], array_keys($data['date_parts']));
        $html = view('ticketnumber::partials.form', $data + ['errors' => new \Illuminate\Support\ViewErrorBag()])->render();
        $nonce = \Helper::cspNonceAttr();
        $this->assertStringContainsString('<style ' . $nonce . '>', $html);
        $this->assertStringContainsString('<script ' . $nonce . '>', $html);
        $this->assertSame(1, substr_count($html, '<script'));
        $this->assertStringContainsString('<span class="tn-next-ref tn-mono">' . e($data['preview']) . '</span>', $html);
        // Subject matching stays off by default and the warning is hidden until it is switched on.
        $this->assertStringNotContainsString('name="match_subject" value="1" checked', $html);
        $this->assertStringContainsString('class="tn-risk "', $html);
    }

    public function test_list_css_hook_carries_the_nonce()
    {
        ob_start();
        Hooks::css();
        $css = ob_get_clean();
        $this->assertStringStartsWith('<style' . \Helper::cspNonceAttr() . '>', $css);
    }
}

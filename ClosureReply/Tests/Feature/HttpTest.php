<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClosureReply\Entities\Setting;
use Modules\ClosureReply\Tests\TestCase;

/** Requests through the real HTTP kernel: routes, web + auth middleware, CSRF, full layout. */
class HttpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The session store is a singleton that keeps data across requests in
        // one process; start every test with an empty one.
        $this->app['session.store']->flush();
    }

    /** Module routes carry core's subdirectory prefix, which under the PHPUnit CLI comes from the script path. */
    private function url($path)
    {
        $prefix = trim(\Helper::getSubdirectory(), '/');
        return '/' . ($prefix !== '' ? $prefix . '/' : '') . ltrim($path, '/');
    }

    private function send(Request $request)
    {
        return $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($request);
    }

    private function cookies($response)
    {
        $out = [];
        foreach ($response->headers->getCookies() as $c) {
            $out[$c->getName()] = $c->getValue();
        }
        return $out;
    }

    public function test_guests_are_sent_to_login()
    {
        $mb = $this->makeMailbox();
        $resp = $this->send(Request::create($this->url('/mailbox/' . $mb->id . '/closure-reply'), 'GET'));
        $this->assertSame(302, $resp->getStatusCode());
        $this->assertStringContainsString('/login', $resp->headers->get('Location'));
    }

    public function test_non_admin_gets_403_over_http()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser(false);
        $mb->users()->attach($u->id);
        \Auth::login($u);
        $resp = $this->send(Request::create($this->url('/mailbox/' . $mb->id . '/closure-reply'), 'GET'));
        $this->assertSame(403, $resp->getStatusCode());
    }

    public function test_save_and_preview_are_post_only()
    {
        $mb = $this->makeMailbox();
        foreach (['/closure-reply/preview'] as $p) {
            try {
                app('router')->getRoutes()->match(Request::create($this->url('/mailbox/' . $mb->id . $p), 'GET'));
                $this->fail('GET matched ' . $p);
            } catch (\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $e) {
                $this->addToAssertionCount(1);
            }
        }
        // GET on the settings URL is the page, never a save.
        $route = app('router')->getRoutes()->match(Request::create($this->url('/mailbox/' . $mb->id . '/closure-reply'), 'GET'));
        $this->assertSame('closurereply.settings', $route->getName());
    }

    public function test_save_without_a_csrf_token_is_rejected()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $resp = $this->send(Request::create($this->url('/mailbox/' . $mb->id . '/closure-reply'), 'POST', $this->input(['_token' => 'wrong'])));
        $this->assertGreaterThanOrEqual(400, $resp->getStatusCode());
        $this->assertNull(Setting::find($mb->id));
    }

    public function test_admin_page_save_and_preview_over_http()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->makeUser(true));
        $this->clockAt('2026-12-21 09:00');

        $page = $this->send(Request::create($this->url('/mailbox/' . $mb->id . '/closure-reply'), 'GET'));
        $this->assertSame(200, $page->getStatusCode());
        $html = $page->getContent();
        $this->assertTrue((bool) preg_match('/name="_token" value="([^"]+)"/', $html, $m));
        // The full layout rendered, with the module's link in the mailbox settings menu.
        $this->assertStringContainsString('/mailbox/' . $mb->id . '/closure-reply"><i class="glyphicon glyphicon-calendar"></i> Closures</a>', $html);
        $this->assertStringContainsString('id="cr-preview-btn"', $html);
        $this->assertStringContainsString('<script ' . \Helper::cspNonceAttr() . '>' . "\n(function () {\n    var form = document.getElementById('cr-form');", $html, 'inline script carries the CSP nonce');
        $this->assertStringContainsString('<style ' . \Helper::cspNonceAttr() . '>' . "\n.cr {", $html, 'inline style carries the CSP nonce');
        $cookies = $this->cookies($page);

        $resp = $this->send(Request::create($this->url('/mailbox/' . $mb->id . '/closure-reply'), 'POST', $this->input(['_token' => $m[1]]), $cookies));
        $this->assertSame(302, $resp->getStatusCode());
        $this->assertTrue(Setting::find($mb->id)->enabled);

        $prev = $this->send(Request::create($this->url('/mailbox/' . $mb->id . '/closure-reply/preview'), 'POST',
            $this->input(['_token' => $m[1], 'preview_at' => '2026-12-28T11:00', 'closures' => [['start' => '2026-12-24', 'end' => '2027-01-05', 'label' => '<b>Break</b>']]]), $cookies));
        $this->assertSame(200, $prev->getStatusCode());
        $body = $prev->getContent();
        $this->assertStringContainsString('id="cr-preview-reopen">Wednesday, January 6, 2027 at 10:00 AM<', $body);
        $this->assertStringContainsString('is closed for &lt;b&gt;Break&lt;/b&gt;.', $body);
        $this->assertStringNotContainsString('<b>Break</b>', $body);
        $this->assertSame('Winter break', \Modules\ClosureReply\Services\Settings::closures($mb->id)[0]['label'], 'preview did not save');
    }
}

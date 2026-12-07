<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Feature;

use Illuminate\Http\Request;
use Modules\SavedReplies\Entities\SavedReply;
use Modules\SavedReplies\Tests\TestCase;

/** Requests through the real HTTP kernel: routes, web + auth middleware, CSRF. */
class HttpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The session store is a singleton that merges data across requests in one
        // process. A password hash left by an earlier test would log the next user out.
        $this->app['session.store']->flush();
    }

    /**
     * Module routes get core's subdirectory prefix, which under the PHPUnit CLI
     * (APP_URL on localhost) is derived from the phpunit script path. Build
     * URLs the same way so they match.
     */
    private function url($path)
    {
        $prefix = trim(\Helper::getSubdirectory(), '/');
        return '/' . ($prefix !== '' ? $prefix . '/' : '') . ltrim($path, '/');
    }

    private function send(Request $request)
    {
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        $response = $kernel->handle($request);
        return $response;
    }

    public function test_guests_are_redirected_to_login()
    {
        $resp = $this->send(Request::create($this->url('/sr/saved-replies'), 'GET'));
        $this->assertSame(302, $resp->getStatusCode());
        $this->assertStringContainsString('/login', $resp->headers->get('Location'));
    }

    public function test_signed_in_user_gets_the_picker_json()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $mb);
        $this->reply($u, $mb, 'Over HTTP');
        \Auth::login($u);

        $resp = $this->send(Request::create($this->url('/sr/saved-replies/picker'), 'GET', ['mailbox_id' => $mb->id]));
        $this->assertSame(200, $resp->getStatusCode());
        $data = json_decode($resp->getContent(), true);
        $this->assertSame('Over HTTP', $data['replies'][0]['name']);
    }

    public function test_delete_without_csrf_token_is_rejected()
    {
        $u = $this->makeUser();
        $r = $this->reply($u);
        \Auth::login($u);

        $resp = $this->send(Request::create($this->url('/sr/saved-replies/' . $r->id . '/delete'), 'POST', ['_token' => 'wrong']));
        $this->assertGreaterThanOrEqual(400, $resp->getStatusCode());
        $this->assertNotNull(SavedReply::find($r->id));

        // Control: the same request with the session's token goes through.
        $resp = $this->send(Request::create($this->url('/sr/saved-replies/' . $r->id . '/delete'), 'POST', ['_token' => $this->app['session.store']->token()]));
        $this->assertSame(302, $resp->getStatusCode());
        $this->assertNull(SavedReply::find($r->id));
    }

    public function test_delete_is_not_reachable_with_get()
    {
        $r = $this->reply($this->makeUser());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException::class);
        app('router')->getRoutes()->match(Request::create($this->url('/sr/saved-replies/' . $r->id . '/delete'), 'GET'));
    }

    public function test_create_over_http_with_session_and_csrf_token()
    {
        $u = $this->makeUser();
        \Auth::login($u);

        $form = $this->send(Request::create($this->url('/sr/saved-replies/create'), 'GET'));
        $this->assertSame(200, $form->getStatusCode());
        $this->assertTrue((bool) preg_match('/name="_token" value="([^"]+)"/', $form->getContent(), $m));
        $cookies = [];
        foreach ($form->headers->getCookies() as $c) {
            $cookies[$c->getName()] = $c->getValue();
        }

        $resp = $this->send(Request::create($this->url('/sr/saved-replies'), 'POST', [
            '_token' => $m[1],
            'name' => 'Made over HTTP',
            'body' => '<p>Hello {%customer.firstName%}</p><script>alert(1)</script>',
            'mailbox_id' => '',
        ], $cookies));

        $this->assertSame(302, $resp->getStatusCode());
        $r = SavedReply::where('name', 'Made over HTTP')->firstOrFail();
        $this->assertSame((int) $u->id, (int) $r->user_id);
        $this->assertStringContainsString('{%customer.firstName%}', $r->body);
        $this->assertStringNotContainsString('script', $r->body);
    }

    public function test_index_page_lists_only_visible_replies_and_escapes_them()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $mb);
        $this->reply($u, null, '<script>alert("n")</script>', '<p>&lt;b&gt;not bold&lt;/b&gt;</p>');
        $this->reply($u, $mb, 'Team reply');
        $this->reply($this->makeUser(), null, 'Other persons reply');
        \Auth::login($u);

        $html = $this->send(Request::create($this->url('/sr/saved-replies'), 'GET'))->getContent();

        $this->assertStringContainsString('&lt;script&gt;alert(&quot;n&quot;)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert("n")', $html);
        $this->assertStringContainsString('&lt;b&gt;not bold&lt;/b&gt;', $html);
        $this->assertStringContainsString('Team reply', $html);
        $this->assertStringNotContainsString('Other persons reply', $html);
        // The Manage menu carries the link for a plain user.
        $this->assertStringContainsString('>Saved Replies</a></li>', $html);
    }

    public function test_edit_page_escapes_the_stored_body_inside_the_textarea()
    {
        $u = $this->makeUser();
        $r = $this->reply($u, null, 'x', '<p>Hi</p></textarea><b>out</b>');
        \Auth::login($u);
        $html = $this->send(Request::create($this->url('/sr/saved-replies/' . $r->id . '/edit'), 'GET'))->getContent();
        $this->assertStringContainsString('&lt;/textarea&gt;&lt;b&gt;out&lt;/b&gt;', $html);
    }

    public function test_conversation_page_carries_the_editor_button_script()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $mb);
        $conv = $this->conversation($mb);
        \Auth::login($u);

        $html = $this->send(Request::create($this->url('/conversation/' . $conv->id), 'GET', ['folder_id' => $conv->folder_id]))->getContent();

        $this->assertMatchesRegularExpression('#<script[^>]*nonce="[^"]+"[^>]*>(?:(?!</script>).)*fs_conv_editor_buttons\.sr_replies#s', $html);
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Feature;

use Illuminate\Http\Request;
use Modules\SavedReplies\Entities\SavedReply;
use Modules\SavedReplies\Services\SavedReplyService;
use Modules\SavedReplies\Tests\TestCase;

/**
 * Array-valued parameters (`name[]=x`, `?mailbox_id[]=1`) must give a normal
 * answer, never an HTTP 500, and must never be read as an id.
 */
class MalformedInputTest extends TestCase
{
    const BASE = '/sr/saved-replies';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['session.store']->flush();
    }

    private function url($path)
    {
        $prefix = trim(\Helper::getSubdirectory(), '/');

        return '/' . ($prefix !== '' ? $prefix . '/' : '') . ltrim(self::BASE . $path, '/');
    }

    private function send(Request $request)
    {
        return $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($request);
    }

    /** Start the session with a GET, as a browser would, and return its CSRF token. */
    private function token()
    {
        $this->send(Request::create($this->url(''), 'GET'));

        return $this->app['session.store']->token();
    }

    public function test_validate_rejects_array_fields_without_an_error()
    {
        $u = $this->makeUser(true);
        list($errors) = SavedReplyService::validate(['name' => ['x'], 'body' => ['<p>x</p>'], 'mailbox_id' => ['1']], $u);

        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('body', $errors);
        $this->assertArrayHasKey('mailbox_id', $errors);
    }

    public function test_post_with_array_fields_redirects_with_errors_instead_of_500()
    {
        $u = $this->makeUser();
        \Auth::login($u);

        foreach ([['name' => ['x'], 'body' => 'x'], ['name' => 'x', 'body' => ['x']], ['name' => 'x', 'body' => 'x', 'mailbox_id' => ['1']]] as $fields) {
            $resp = $this->send(Request::create($this->url(''), 'POST', $fields + ['_token' => $this->token()]));
            $this->assertSame(302, $resp->getStatusCode(), json_encode($fields));
        }
        $this->assertSame(0, SavedReply::count());
    }

    public function test_update_with_array_fields_redirects_instead_of_500()
    {
        $u = $this->makeUser();
        $r = $this->reply($u, null, 'Keep');
        \Auth::login($u);

        $resp = $this->send(Request::create($this->url('/' . $r->id), 'POST', ['name' => ['x'], 'body' => 'x', '_token' => $this->token()]));

        $this->assertSame(302, $resp->getStatusCode());
        $this->assertSame('Keep', $r->fresh()->name);
    }

    public function test_array_mailbox_id_is_not_read_as_a_mailbox()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser(true);
        $this->reply($u, $mb, 'In box');
        \Auth::login($u);

        $resp = $this->send(Request::create($this->url('/picker'), 'GET', ['mailbox_id' => [(string) $mb->id]]));
        $this->assertSame(403, $resp->getStatusCode());

        $resp = $this->send(Request::create($this->url('/create'), 'GET', ['mailbox_id' => [(string) $mb->id]]));
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertDoesNotMatchRegularExpression('/<option value="' . $mb->id . '"\s+selected/', $resp->getContent());
    }

    public function test_render_with_array_ids_does_not_fail()
    {
        $mb = $this->makeMailbox();
        $u = $this->makeUser();
        $this->grant($u, $mb);
        $r = $this->reply($u, null, 'x', '<p>Hello</p>');
        \Auth::login($u);

        $resp = $this->send(Request::create($this->url('/' . $r->id . '/render'), 'GET', ['conversation_id' => ['1'], 'mailbox_id' => ['1']]));
        $this->assertSame(403, $resp->getStatusCode());

        // An array conversation id is ignored and the mailbox id is used.
        $resp = $this->send(Request::create($this->url('/' . $r->id . '/render'), 'GET', ['conversation_id' => ['1'], 'mailbox_id' => (string) $mb->id]));
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertStringContainsString('Hello', json_decode($resp->getContent(), true)['html']);
    }
}

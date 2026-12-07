<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Services\Checklist;
use Modules\ClientFiles\Services\Households;
use Modules\ClientFiles\Tests\TestCase;

/** Requests through the real HTTP kernel: routes, web + auth middleware, CSRF. */
class HttpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The session store is a process-wide singleton; start every test clean.
        $this->app['session.store']->flush();
    }

    /** Module routes carry core's subdirectory prefix, which under the CLI comes from the script path. */
    private function url($path)
    {
        $prefix = trim(\Helper::getSubdirectory(), '/');
        return '/' . ($prefix !== '' ? $prefix . '/' : '') . ltrim($path, '/');
    }

    private function send($method, $path, array $data = [])
    {
        $req = Request::create($this->url($path), $method, $data);
        $req->headers->set('Accept', 'application/json');
        return $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($req);
    }

    /** The session's CSRF token, after one request has started the session. */
    private function token()
    {
        $this->send('GET', '/client-files/households/search', ['q' => '']);
        return $this->app['session.store']->token();
    }

    private function setup_file()
    {
        $mb = $this->makeMailbox();
        $u = $this->agent([$mb]);
        $conv = $this->incoming($mb, $this->makeCustomer());
        \Auth::login($u);
        return [ClientFile::fileFor($conv->id), $u, $conv];
    }

    public function test_state_changing_routes_reject_get()
    {
        $paths = ['/client-files/1/items', '/client-files/1/items/1/status', '/client-files/1/items/1/remove',
            '/client-files/1/waiting', '/client-files/1/reminder', '/client-files/households',
            '/client-files/households/1/members', '/client-files/households/1/members/1/remove',
            '/client-files/households/1/rename', '/client-files/households/1/delete'];
        foreach ($paths as $p) {
            try {
                app('router')->getRoutes()->match(Request::create($this->url($p), 'GET'));
                $this->fail('GET matched ' . $p);
            } catch (\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $e) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_adding_an_item_needs_the_csrf_token()
    {
        [$file] = $this->setup_file();

        $bad = $this->send('POST', "/client-files/{$file->id}/items", ['_token' => 'wrong', 'name' => 'Pension slip']);
        $this->assertGreaterThanOrEqual(400, $bad->getStatusCode());
        $this->assertNotContains('Pension slip', Checklist::items($file)->pluck('name')->all());

        $ok = $this->send('POST', "/client-files/{$file->id}/items", ['_token' => $this->token(), 'name' => 'Pension slip']);
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertContains('Pension slip', Checklist::items($file)->pluck('name')->all());
    }

    public function test_reminder_over_http_makes_a_draft_and_returns_its_url()
    {
        [$file, , $conv] = $this->setup_file();

        $resp = $this->send('POST', "/client-files/{$file->id}/reminder", ['_token' => $this->token()]);

        $this->assertSame(200, $resp->getStatusCode());
        $body = json_decode($resp->getContent(), true);
        $this->assertSame('draft', $body['status']);
        $this->assertSame($conv->id, $body['conversation_id']);
        $this->assertStringContainsString('/conversation/' . $conv->id, $body['url']);
    }

    public function test_household_merge_refusal_reaches_the_browser_as_json()
    {
        [, , $conv] = $this->setup_file();
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $this->incoming($conv->mailbox, $b); // the user must see one of b's conversations
        $one = Households::create('One', $a, null);
        Households::create('Two', $b, null);

        $resp = $this->send('POST', "/client-files/households/{$one->id}/members", ['_token' => $this->token(), 'customer_id' => $b->id]);

        $this->assertSame(422, $resp->getStatusCode());
        $this->assertStringContainsString('cannot be merged', json_decode($resp->getContent(), true)['msg']);
    }

    public function test_search_over_http_returns_at_most_ten()
    {
        $this->setup_file();
        $tag = 'hx' . mt_rand(1000, 9999);
        for ($i = 0; $i < 11; $i++) {
            \App\Customer::create("{$tag}{$i}@example.test", ['first_name' => 'Kim', 'last_name' => $tag]);
        }

        $resp = $this->send('GET', '/client-files/households/search', ['q' => $tag]);

        $this->assertSame(200, $resp->getStatusCode());
        $this->assertCount(10, json_decode($resp->getContent(), true)['results']);
    }

    public function test_array_and_malformed_parameters_get_422_not_500()
    {
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $other = $this->makeCustomer();
        $conv = $this->incoming($mb, $cust);
        $this->incoming($mb, $other);
        $file = ClientFile::fileFor($conv->id);
        $item = Checklist::items($file)->first()->id;
        $hh = Households::create('H', $cust, null);
        \Auth::login($this->makeUser(true));
        $token = $this->token();
        $stage = \Modules\ClientFiles\Entities\Stage::first_stage()->id;
        $cases = [
            ['GET', '/client-files/households/search', ['q' => ['ab']]],
            ['GET', '/client-files', ['mine' => ['1']]],
            ['POST', "/client-files/conversation/{$conv->id}/move", ['file_id' => 'new', 'label' => ['x']]],
            ['POST', "/client-files/conversation/{$conv->id}/move", ['file_id' => [(string) $file->id]]],
            ['POST', "/client-files/conversation/{$conv->id}/move", ['file_id' => $file->id . 'x']],
            ['POST', "/client-files/conversation/{$conv->id}/move", []],
            ['POST', '/client-files/households', ['customer_id' => [(string) $other->id], 'name' => 'x']],
            ['POST', '/client-files/households', ['customer_id' => (string) $other->id, 'name' => ['x']]],
            ['POST', "/client-files/households/{$hh->id}/members", ['customer_id' => [(string) $other->id]]],
            ['POST', "/client-files/households/{$hh->id}/rename", ['name' => ['x']]],
            ['POST', "/client-files/{$file->id}/items", ['name' => ['x']]],
            ['POST', "/client-files/{$file->id}/items/{$item}/status", ['status' => ['received']]],
            ['POST', "/client-files/{$file->id}/waiting", ['on' => ['1']]],
            ['POST', "/client-files/{$file->id}/stage", ['stage_id' => [(string) $stage]]],
            ['POST', '/client-files/checklist', ['names' => ['x']]],
            ['POST', '/client-files/stages', ['stages' => 'x']],
            ['POST', '/client-files/stages', ['stages' => [['name' => ['x']]]]],
            ['POST', '/client-files/stages', ['stages' => [['name' => 'x', 'assign_mode' => ['pool']]]]],
            ['POST', '/client-files/stages', ['stages' => [['name' => 'x', 'owner_user_id' => ['1']]]]],
            ['POST', '/client-files/stages', ['stages' => [['name' => 'x', 'users' => [['1']]]]]],
            ['POST', '/client-files/stages', ['stages' => [['id' => [(string) $stage], 'name' => 'x']]]],
            ['POST', '/client-files/stages', ['stages' => [['name' => 'x', 'is_final' => ['1']]]]],
        ];
        $stages_before = \DB::table('cf_stages')->orderBy('id')->get()->toJson();
        foreach ($cases as [$method, $path, $data]) {
            $resp = $this->send($method, $path, $method === 'POST' ? $data + ['_token' => $token] : $data);
            $this->assertSame(422, $resp->getStatusCode(), $method . ' ' . $path . ' ' . json_encode($data));
        }
        $this->assertSame($file->id, ClientFile::fileFor($conv->id)->id);
        $this->assertSame([$cust->id], Households::memberIds($hh->id));
        $this->assertSame('H', Households::find($hh->id)->name);
        $this->assertNull(Households::ofCustomer($other->id));
        $this->assertNull($file->fresh()->waiting_since);
        $this->assertSame('outstanding', Checklist::items($file)->first()->status);
        $this->assertSame($stages_before, \DB::table('cf_stages')->orderBy('id')->get()->toJson());

        // rename keeps its earlier contract: an array label is ignored.
        $resp = $this->send('POST', "/client-files/{$file->id}/rename", ['label' => ['x'], '_token' => $token]);
        $this->assertSame(200, $resp->getStatusCode());
    }

    public function test_guests_cannot_reach_the_routes()
    {
        $resp = $this->send('GET', '/client-files/households/search', ['q' => 'ab']);
        $this->assertContains($resp->getStatusCode(), [302, 401]);
    }
}

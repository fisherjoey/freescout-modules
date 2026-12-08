<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Tests\TestCase;

/** The 0.4.0 routes through the real HTTP kernel: POST only, CSRF, 422 for arrays. */
class HttpNewRoutesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['session.store']->flush();
    }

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

    private function token()
    {
        $this->send('GET', '/client-files/households/search', ['q' => '']);
        return $this->app['session.store']->token();
    }

    private function fileAndAdmin()
    {
        $mb = $this->makeMailbox();
        $conv = $this->incoming($mb, $this->makeCustomer());
        \Auth::login($this->makeUser(true));
        return ClientFile::fileFor($conv->id);
    }

    public function test_new_state_changing_routes_reject_get()
    {
        foreach ($this->postPaths() as $p) {
            try {
                app('router')->getRoutes()->match(Request::create($this->url($p), 'GET'));
                $this->fail('GET matched ' . $p);
            } catch (\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $e) {
                $this->assertTrue(true);
            }
        }
    }

    protected function postPaths()
    {
        return ['/client-files/1/due', '/client-files/settings/due', '/client-files/1/return-type',
            '/client-files/checklist/templates', '/client-files/checklist/templates/1/delete',
            '/client-files/away', '/client-files/away/1/clear'];
    }

    public function test_due_date_needs_the_csrf_token()
    {
        $file = $this->fileAndAdmin();

        $bad = $this->send('POST', "/client-files/{$file->id}/due", ['_token' => 'wrong', 'due_date' => '2027-04-30']);
        $this->assertGreaterThanOrEqual(400, $bad->getStatusCode());
        $this->assertNull(\DB::table('cf_files')->where('id', $file->id)->value('due_date'));

        $date = now()->addMonths(2)->format('Y-m-d');
        $ok = $this->send('POST', "/client-files/{$file->id}/due", ['_token' => $this->token(), 'due_date' => $date]);
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame($date, \DB::table('cf_files')->where('id', $file->id)->value('due_date'));
    }

    public function test_due_default_needs_the_csrf_token()
    {
        $this->fileAndAdmin();

        $this->send('POST', '/client-files/settings/due', ['_token' => 'wrong', 'due_default' => 'fixed', 'due_month' => '4', 'due_day' => '30']);
        $this->assertNull(\Modules\ClientFiles\Services\DueDates::defaultRule());

        $ok = $this->send('POST', '/client-files/settings/due', ['_token' => $this->token(), 'due_default' => 'fixed', 'due_month' => '4', 'due_day' => '30']);
        $this->assertSame(302, $ok->getStatusCode());
        $this->assertSame([4, 30], \Modules\ClientFiles\Services\DueDates::defaultRule());
    }

    public function test_array_parameters_on_due_routes_get_422()
    {
        $file = $this->fileAndAdmin();
        $token = $this->token();
        $cases = [
            ['POST', "/client-files/{$file->id}/due", ['due_date' => ['2027-04-30']]],
            ['POST', '/client-files/settings/due', ['due_default' => ['none']]],
            ['POST', '/client-files/settings/due', ['due_default' => 'fixed', 'due_month' => ['4'], 'due_day' => '1']],
            ['GET', '/client-files', ['sort' => ['due']]],
        ];
        foreach ($cases as [$method, $path, $data]) {
            $resp = $this->send($method, $path, $method === 'POST' ? $data + ['_token' => $token] : $data);
            $this->assertSame(422, $resp->getStatusCode(), $path . ' ' . json_encode($data));
        }
        $this->assertNull(\DB::table('cf_files')->where('id', $file->id)->value('due_date'));
    }

    public function test_return_type_and_template_routes_need_the_csrf_token()
    {
        $file = $this->fileAndAdmin();
        $corp = \DB::table('cf_checklist_templates')->where('name', 'Corporate')->value('id');

        $this->send('POST', "/client-files/{$file->id}/return-type", ['_token' => 'wrong', 'template_id' => $corp]);
        $this->send('POST', '/client-files/checklist/templates', ['_token' => 'wrong', 'name' => 'Students']);
        $this->send('POST', "/client-files/checklist/templates/{$corp}/delete", ['_token' => 'wrong']);
        $this->assertNotSame((int) $corp, (int) $file->fresh()->template_id);
        $this->assertSame(4, \DB::table('cf_checklist_templates')->count());

        $token = $this->token();
        $ok = $this->send('POST', "/client-files/{$file->id}/return-type", ['_token' => $token, 'template_id' => $corp]);
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame((int) $corp, (int) $file->fresh()->template_id);
        $this->send('POST', '/client-files/checklist/templates', ['_token' => $token, 'name' => 'Students']);
        $this->assertSame(5, \DB::table('cf_checklist_templates')->count());
    }

    public function test_array_parameters_on_template_routes_get_422()
    {
        $file = $this->fileAndAdmin();
        $token = $this->token();
        $cases = [
            ['POST', "/client-files/{$file->id}/return-type", ['template_id' => ['1']]],
            ['POST', '/client-files/checklist/templates', ['name' => ['x']]],
            ['POST', '/client-files/checklist', ['template_id' => ['1'], 'names' => 'x']],
            ['GET', '/client-files/checklist', ['template' => ['1']]],
        ];
        foreach ($cases as [$method, $path, $data]) {
            $resp = $this->send($method, $path, $method === 'POST' ? $data + ['_token' => $token] : $data);
            $this->assertSame(422, $resp->getStatusCode(), $path . ' ' . json_encode($data));
        }
    }

    public function test_away_routes_need_the_csrf_token_and_refuse_arrays()
    {
        $mb = $this->makeMailbox();
        $me = $this->makeUser(false, 'Ivy');
        $mb->users()->attach($me->id);
        $other = $this->makeUser(false, 'Pat');
        \Auth::login($me);
        $data = ['starts_on' => now()->format('Y-m-d'), 'ends_on' => now()->addDays(3)->format('Y-m-d'), 'delegate_user_id' => (string) $other->id];

        $this->send('POST', '/client-files/away', $data + ['_token' => 'wrong']);
        $this->assertSame(0, \DB::table('cf_away')->count());

        $token = $this->token();
        $resp = $this->send('POST', '/client-files/away', ['starts_on' => [$data['starts_on']]] + $data + ['_token' => $token]);
        $this->assertSame(422, $resp->getStatusCode());
        $ok = $this->send('POST', '/client-files/away', $data + ['_token' => $token]);
        $this->assertSame(200, $ok->getStatusCode());
        $id = \DB::table('cf_away')->value('id');

        $this->send('POST', "/client-files/away/{$id}/clear", ['_token' => 'wrong']);
        $this->assertNull(\DB::table('cf_away')->where('id', $id)->value('ended_at'));
        $this->assertSame(200, $this->send('POST', "/client-files/away/{$id}/clear", ['_token' => $token])->getStatusCode());
        $this->assertNotNull(\DB::table('cf_away')->where('id', $id)->value('ended_at'));
    }
}

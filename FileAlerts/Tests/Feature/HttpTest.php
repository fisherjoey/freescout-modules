<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Illuminate\Http\Request;
use Modules\FileAlerts\Http\Controllers\AlertsController;
use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Services\Settings;
use Modules\FileAlerts\Tests\TestCase;

/** The admin page through the real HTTP kernel: routes, auth, CSRF, admin check, full layout. */
class HttpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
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

    /** GET the page as the signed-in user; returns [response, token, cookies]. */
    private function page()
    {
        $resp = $this->send(Request::create($this->url('/file-alerts'), 'GET'));
        preg_match('/name="_token" value="([^"]+)"/', $resp->getContent(), $m);
        return [$resp, $m[1] ?? null, $this->cookies($resp)];
    }

    private function input(array $over = [])
    {
        return array_merge([
            'pool_enabled' => '1', 'digest_enabled' => '1', 'weekly_enabled' => '1',
            'default_days' => '5', 'quiet_start' => '20:00', 'quiet_end' => '07:00', 'quiet_tz' => 'America/Edmonton',
        ], $over);
    }

    public function test_guests_are_sent_to_login()
    {
        $resp = $this->send(Request::create($this->url('/file-alerts'), 'GET'));
        $this->assertSame(302, $resp->getStatusCode());
        $this->assertStringContainsString('/login', $resp->headers->get('Location'));
    }

    public function test_non_admins_get_403_on_every_route()
    {
        \Auth::login($this->makeUser(false));
        [$page, $token, $cookies] = $this->page();
        $this->assertSame(403, $page->getStatusCode());
        // A valid token from another page, so only the admin check can refuse.
        $resp = $this->send(Request::create($this->url('/client-files'), 'GET'));
        preg_match('/name="csrf-token" content="([^"]+)"/', $resp->getContent(), $m);
        $cookies = $this->cookies($resp);
        foreach (['/file-alerts', '/file-alerts/test'] as $path) {
            $r = $this->send(Request::create($this->url($path), 'POST', $this->input(['_token' => $m[1] ?? '', 'default_days' => '9']), $cookies));
            $this->assertSame(403, $r->getStatusCode(), $path);
        }
        $this->assertSame(5, Settings::defaultDays());
        $this->assertSame(0, \DB::table('fa_runs')->count());
    }

    public function test_controller_refuses_non_admins_directly_too()
    {
        \Auth::login($this->makeUser(false));
        foreach (['index', 'save', 'test'] as $action) {
            try {
                $c = app(AlertsController::class);
                $action === 'index' ? $c->index() : $c->$action(Request::create('/file-alerts', 'POST', $this->input()));
                $this->fail($action . ' did not refuse');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_post_without_a_valid_csrf_token_is_rejected()
    {
        \Auth::login($this->admin());
        $resp = $this->send(Request::create($this->url('/file-alerts'), 'POST', $this->input(['_token' => 'wrong', 'default_days' => '9'])));
        $this->assertGreaterThanOrEqual(400, $resp->getStatusCode());
        $this->assertSame(5, Settings::defaultDays());
        $resp = $this->send(Request::create($this->url('/file-alerts/test'), 'POST', ['_token' => 'wrong']));
        $this->assertGreaterThanOrEqual(400, $resp->getStatusCode());
        $this->assertSame(0, \DB::table('fa_runs')->count());
    }

    public function test_save_is_post_only()
    {
        $route = app('router')->getRoutes()->match(Request::create($this->url('/file-alerts'), 'GET'));
        $this->assertSame('filealerts.settings', $route->getName());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException::class);
        app('router')->getRoutes()->match(Request::create($this->url('/file-alerts/test'), 'GET'));
    }

    public function test_admin_page_renders_in_the_full_layout_with_nonces()
    {
        $prep = $this->stage('Prep <script>x</script>', 'pool');
        \Auth::login($this->admin());
        [$resp, $token] = $this->page();
        $this->assertSame(200, $resp->getStatusCode());
        $html = $resp->getContent();
        $this->assertNotNull($token);
        $this->assertStringContainsString('<style ' . \Helper::cspNonceAttr() . '>', $html);
        $this->assertStringContainsString('>File alerts</a></li>', $html, 'menu link');
        $this->assertStringContainsString('Prep &lt;script&gt;x&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('Prep <script>x</script>', $html);
        $this->assertStringContainsString('name="thresholds[' . $prep->id . ']"', $html);
        $this->assertStringContainsString('id="fa-test"', $html);
        $this->assertStringContainsString('It has not run yet.', $html);
    }

    public function test_admin_saves_settings_and_stage_limits()
    {
        $prep = $this->stage('Prep', 'pool');
        $review = $this->stage('Review', 'pool');
        \Auth::login($this->admin());
        [, $token, $cookies] = $this->page();
        $resp = $this->send(Request::create($this->url('/file-alerts'), 'POST', $this->input([
            '_token' => $token, 'pool_enabled' => '', 'weekly_enabled' => null, 'default_days' => '8',
            'quiet_start' => '21:30', 'quiet_end' => '06:15', 'quiet_tz' => 'America/Toronto',
            'thresholds' => [$prep->id => '12', $review->id => '0', 999999 => '4'],
        ]), $cookies));
        $this->assertSame(302, $resp->getStatusCode());
        $this->assertFalse(Settings::poolEnabled());
        $this->assertTrue(Settings::digestEnabled());
        $this->assertFalse(Settings::weeklyEnabled());
        $this->assertSame(8, Settings::defaultDays());
        $this->assertSame('21:30', Settings::quietStart());
        $this->assertSame('06:15', Settings::quietEnd());
        $this->assertSame('America/Toronto', Settings::quietTimezone());
        $this->assertSame([$prep->id => 12, $review->id => 0], Settings::overrides());

        // Clearing a stage's box goes back to the default.
        $this->send(Request::create($this->url('/file-alerts'), 'POST', $this->input(['_token' => $token, 'thresholds' => [$prep->id => '']]), $cookies));
        $this->assertSame([], Settings::overrides());
    }

    public function test_invalid_values_save_nothing_and_say_why()
    {
        \Auth::login($this->admin());
        [, $token, $cookies] = $this->page();
        foreach ([['default_days' => '0'], ['default_days' => 'abc'], ['default_days' => '400'], ['quiet_start' => '25:00'],
                  ['quiet_end' => '7am'], ['quiet_tz' => 'Mars/Base']] as $bad) {
            $resp = $this->send(Request::create($this->url('/file-alerts'), 'POST', $this->input(array_merge(['_token' => $token, 'pool_enabled' => '0'], $bad)), $cookies));
            $this->assertSame(302, $resp->getStatusCode());
            $this->assertTrue(Settings::poolEnabled(), json_encode($bad));
            $this->assertNotEmpty(session('flash_error_unescaped'));
        }
        $stage = $this->stage('Prep', 'pool');
        $errors = Settings::save($this->input(['thresholds' => [$stage->id => '-1']]));
        $this->assertCount(1, $errors);
        $this->assertSame([], Settings::overrides());
    }

    public function test_array_params_give_422()
    {
        \Auth::login($this->admin());
        [, $token, $cookies] = $this->page();
        $stage = $this->stage('Prep', 'pool');
        // Core has no 422 error page; in debug mode Laravel would hand the
        // response to Whoops, which this install does not ship.
        $debug = config('app.debug');
        config(['app.debug' => false]);
        foreach ([['default_days' => ['5']], ['quiet_tz' => ['a' => 'b']], ['pool_enabled' => ['1']],
                  ['thresholds' => 'x'], ['thresholds' => [$stage->id => ['3']]]] as $bad) {
            $resp = $this->send(Request::create($this->url('/file-alerts'), 'POST', $this->input(array_merge(['_token' => $token], $bad)), $cookies));
            $this->assertSame(422, $resp->getStatusCode(), json_encode($bad));
        }
        config(['app.debug' => $debug]);
        $this->assertSame([], Settings::overrides());
        $this->assertSame(5, Settings::defaultDays());
    }

    public function test_test_digest_goes_to_the_admin_only_and_is_not_counted_as_todays_list()
    {
        $mb = $this->makeMailbox();
        $admin = $this->admin('Boss');
        $ann = $this->agent([$mb], 'Ann');
        $prep = $this->stage('Prep', 'pool');
        $this->file($prep, ['mailbox' => $mb, 'owner' => $admin, 'due' => '2026-12-01']);
        $this->file($prep, ['mailbox' => $mb, 'owner' => $ann, 'due' => '2026-12-01']);
        \Auth::login($admin);
        [, $token, $cookies] = $this->page();
        $resp = $this->send(Request::create($this->url('/file-alerts/test'), 'POST', ['_token' => $token], $cookies));
        $this->assertSame(302, $resp->getStatusCode());
        $this->assertSame([$admin->id, $admin->id], $this->emailedIds());
        $kinds = array_map(function ($j) {
            return $j->kind;
        }, $this->emails());
        sort($kinds);
        $this->assertSame([SendAlertEmail::DIGEST, SendAlertEmail::WEEKLY], $kinds);
        foreach ($this->emails() as $job) {
            $this->assertTrue($job->payload['test']);
        }
        $this->assertSame(0, \DB::table('fa_digests')->count(), 'a test never uses up the day');
        $this->assertSame(1, \DB::table('fa_runs')->where('kind', 'test')->where('user_id', $admin->id)->count());
        $this->assertStringContainsString('A test digest is on its way to ' . e($admin->email), session('flash_success_unescaped'));

        // The real run that morning still sends the admin's list.
        \Modules\FileAlerts\Services\Digest::runScheduled();
        $this->assertSame([$admin->id, $admin->id, $ann->id], $this->emailedIds(SendAlertEmail::DIGEST));
    }

    public function test_test_digest_ignores_the_admins_email_opt_out()
    {
        $admin = $this->admin('Boss');
        $this->unsubscribe($admin, 151);
        \Modules\FileAlerts\Services\Digest::runTest($admin);
        $this->assertSame([$admin->id], $this->emailedIds(SendAlertEmail::DIGEST));
        $sent = $this->deliverEmails();
        $this->assertCount(2, $sent);
    }

    public function test_last_run_panel_shows_counts_and_reasons()
    {
        $mb = $this->makeMailbox();
        $admin = $this->admin('Boss');
        $this->agent([$mb], 'Idle');
        $prep = $this->stage('Prep', 'pool');
        $this->file($prep, ['mailbox' => $mb, 'owner' => $admin, 'due' => '2026-12-01']);
        \Modules\FileAlerts\Services\Digest::runScheduled();
        \Auth::login($admin);
        [$resp] = $this->page();
        $html = $resp->getContent();
        $this->assertMatchesRegularExpression('/id="fa-run-sent">1</', $html);
        $this->assertMatchesRegularExpression('/id="fa-run-skipped">1</', $html);
        $this->assertStringContainsString('People with nothing late, due soon or stuck: 1', $html);
    }

    public function test_no_em_or_en_dashes_in_the_module()
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2), \FilesystemIterator::SKIP_DOTS));
        $checked = 0;
        foreach ($it as $f) {
            if (!preg_match('/\.(php|md|json)$/', $f->getFilename())) {
                continue;
            }
            $text = file_get_contents($f->getPathname());
            $this->assertStringNotContainsString("\u{2014}", $text, $f->getPathname());
            $this->assertStringNotContainsString("\u{2013}", $text, $f->getPathname());
            $checked++;
        }
        $this->assertGreaterThan(20, $checked);
    }

    public function test_flash_text_cannot_become_a_link()
    {
        $this->assertSame('&#91;x&#93;&#40;http://evil&#41; &lt;b&gt;', AlertsController::flashSafe('[x](http://evil) <b>'));
    }

    public function test_menu_link_is_for_admins_only()
    {
        \Auth::login($this->makeUser(false));
        $this->assertSame('', \Modules\FileAlerts\Providers\FileAlertsServiceProvider::menuHtml());
        \Auth::login($this->admin());
        $this->assertStringContainsString('File alerts', \Modules\FileAlerts\Providers\FileAlertsServiceProvider::menuHtml());
    }
}

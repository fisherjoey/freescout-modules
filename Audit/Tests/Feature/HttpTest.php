<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Tests\Feature;

use Illuminate\Http\Request;
use Modules\Audit\Entities\AccessLog;
use Modules\Audit\Entities\Purge;
use Modules\Audit\Services\Csv;
use Modules\Audit\Services\Retention;
use Modules\Audit\Services\Settings;
use Modules\Audit\Tests\TestCase;

/** Requests through the real HTTP kernel: routes, web + auth middleware, CSRF. */
class HttpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The session store is a process-wide singleton; start each test clean.
        $this->app['session.store']->flush();
    }

    /** Module routes carry core's subdirectory prefix, which under the CLI comes from the script path. */
    private function url($path)
    {
        $prefix = trim(\Helper::getSubdirectory(), '/');
        return '/' . ($prefix !== '' ? $prefix . '/' : '') . ltrim($path, '/');
    }

    private function send(Request $request)
    {
        return $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($request);
    }

    private function get($path, array $query = [])
    {
        return $this->send(Request::create($this->url($path), 'GET', $query));
    }

    private function post($path, array $data = [], $withToken = true)
    {
        if ($withToken) {
            $store = $this->app['session.store'];
            if (!$store->token()) {
                $store->regenerateToken();
            }
            $data['_token'] = $store->token();
        }
        return $this->send(Request::create($this->url($path), 'POST', $data));
    }

    private function routes()
    {
        return [
            ['GET', 'audit/log'],
            ['GET', 'audit/log/csv'],
            ['POST', 'audit/log/settings'],
            ['GET', 'audit/retention'],
            ['GET', 'audit/retention/csv'],
            ['POST', 'audit/retention/settings'],
            ['POST', 'audit/retention/purge'],
        ];
    }

    public function test_every_module_route_is_covered_by_this_test()
    {
        $mine = [];
        foreach (\Route::getRoutes() as $r) {
            if (strpos($r->getName() ?? '', 'audit.') === 0) {
                $mine[] = $r->getName();
            }
        }
        $this->assertCount(count($this->routes()), $mine);
    }

    public function test_non_admins_get_403_on_every_route_and_nothing_changes()
    {
        $this->setYears(5);
        $a = $this->conv($this->makeMailbox(), ['closed_at' => '2019-01-01 00:00:00']);
        $plan = Retention::plan();
        \Auth::login($this->agent());

        foreach ($this->routes() as $r) {
            $data = ['retention_years' => '1', 'log_retention_days' => '31', 'phrase' => 'PURGE 1', 'expected_count' => '1', 'fingerprint' => $plan['fingerprint']];
            $resp = $r[0] === 'GET' ? $this->get($r[1]) : $this->post($r[1], $data);
            $this->assertSame(403, $resp->getStatusCode(), $r[0] . ' ' . $r[1]);
        }
        $this->assertTrue(\DB::table('conversations')->where('id', $a)->exists());
        $this->assertSame(5, Settings::retentionYears());
        $this->assertSame(400, Settings::logRetentionDays());
        $this->assertSame(0, AccessLog::count());
        $this->assertSame(0, Purge::count());
    }

    public function test_guests_are_sent_to_login()
    {
        foreach ($this->routes() as $r) {
            $resp = $r[0] === 'GET' ? $this->get($r[1]) : $this->post($r[1]);
            $this->assertSame(302, $resp->getStatusCode(), $r[1]);
            $this->assertStringContainsString('/login', $resp->headers->get('Location'));
        }
    }

    public function test_admin_pages_render_with_menu_links()
    {
        \Auth::login($this->admin());
        foreach (['audit/log', 'audit/retention'] as $p) {
            $resp = $this->get($p);
            $this->assertSame(200, $resp->getStatusCode(), $p);
            $this->assertStringContainsString('>Access log</a></li>', $resp->getContent());
            $this->assertStringContainsString('>Retention</a></li>', $resp->getContent());
        }
    }

    public function test_non_admin_menu_has_no_audit_links()
    {
        \Auth::login($this->agent());
        $this->assertSame('', \Modules\Audit\Providers\AuditServiceProvider::menuHtml());
        \Auth::login($this->admin());
        $this->assertStringContainsString('/audit/log', \Modules\Audit\Providers\AuditServiceProvider::menuHtml());
    }

    public function test_post_routes_reject_a_bad_csrf_token()
    {
        $this->setYears(5);
        $a = $this->conv($this->makeMailbox(), ['closed_at' => '2019-01-01 00:00:00']);
        $plan = Retention::plan();
        \Auth::login($this->admin());

        $data = ['_token' => 'wrong', 'phrase' => 'PURGE 1', 'expected_count' => '1', 'fingerprint' => $plan['fingerprint'], 'retention_years' => '2', 'log_retention_days' => '60'];
        foreach (['audit/retention/purge', 'audit/retention/settings', 'audit/log/settings'] as $p) {
            $resp = $this->send(Request::create($this->url($p), 'POST', $data));
            $this->assertGreaterThanOrEqual(400, $resp->getStatusCode(), $p);
        }
        $this->assertTrue(\DB::table('conversations')->where('id', $a)->exists());
        $this->assertSame(5, Settings::retentionYears());
        $this->assertSame(400, Settings::logRetentionDays());

        // Control: with the session's token the purge goes through.
        $resp = $this->post('audit/retention/purge', ['phrase' => 'PURGE 1', 'expected_count' => '1', 'fingerprint' => $plan['fingerprint']]);
        $this->assertSame(302, $resp->getStatusCode());
        $this->assertFalse(\DB::table('conversations')->where('id', $a)->exists());
    }

    public function test_state_changing_routes_do_not_answer_get()
    {
        foreach (['audit/retention/purge', 'audit/retention/settings', 'audit/log/settings'] as $p) {
            try {
                app('router')->getRoutes()->match(Request::create($this->url($p), 'GET'));
                $this->fail('GET matched ' . $p);
            } catch (\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $e) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_full_purge_flow_over_http()
    {
        $this->setYears(5);
        $mb = $this->makeMailbox();
        $a = $this->conv($mb, ['closed_at' => '2019-01-01 00:00:00']);
        $b = $this->conv($mb, ['closed_at' => '2019-02-01 00:00:00']);
        \Auth::login($this->admin());

        $html = $this->get('audit/retention')->getContent();
        $this->assertStringContainsString('<code class="audit-phrase">PURGE 2</code>', $html);
        $this->assertStringContainsString(route('audit.retention.csv'), $html);
        $this->assertTrue((bool) preg_match('/name="fingerprint" value="([0-9a-f]{64})"/', $html, $m));

        $wrong = $this->post('audit/retention/purge', ['phrase' => 'PURGE 3', 'expected_count' => '2', 'fingerprint' => $m[1]]);
        $this->assertSame(302, $wrong->getStatusCode());
        $this->assertSame(2, \DB::table('conversations')->whereIn('id', [$a, $b])->count());
        $this->assertStringContainsString('phrase did not match', $this->get('audit/retention')->getContent());

        $ok = $this->post('audit/retention/purge', ['phrase' => 'PURGE 2', 'expected_count' => '2', 'fingerprint' => $m[1]]);
        $this->assertSame(302, $ok->getStatusCode());
        $this->assertSame(0, \DB::table('conversations')->whereIn('id', [$a, $b])->count());
        $after = $this->get('audit/retention')->getContent();
        $this->assertStringContainsString('Deleted 2 conversations for good.', $after);
        $this->assertSame(1, Purge::count());
    }

    public function test_retention_page_shows_nothing_until_a_period_is_set()
    {
        $this->conv($this->makeMailbox(), ['closed_at' => '1999-01-01 00:00:00']);
        \Auth::login($this->admin());
        $html = $this->get('audit/retention')->getContent();
        $this->assertStringContainsString('No retention period is set', $html);
        $this->assertStringNotContainsString('au-purge-form', $html);
        $this->assertStringNotContainsString('audit-groups', $html);
        // The CSV refuses as well.
        $this->assertSame(302, $this->get('audit/retention/csv')->getStatusCode());
        $this->assertSame(0, AccessLog::count());
    }

    public function test_saving_settings_over_http()
    {
        \Auth::login($this->admin());
        $this->post('audit/retention/settings', ['retention_years' => '7']);
        $this->assertSame(7, Settings::retentionYears());
        $this->post('audit/retention/settings', ['retention_years' => 'seven']);
        $this->assertSame(7, Settings::retentionYears());
        $this->post('audit/retention/settings', ['retention_years' => '']);
        $this->assertNull(Settings::retentionYears());

        $this->post('audit/log/settings', ['log_retention_days' => '10']);
        $this->assertSame(30, Settings::logRetentionDays());
        $this->post('audit/log/settings', ['log_retention_days' => '730']);
        $this->assertSame(730, Settings::logRetentionDays());
    }

    public function test_access_log_csv_is_filtered_neutralised_and_itself_logged()
    {
        $admin = $this->admin();
        AccessLog::create(['action' => 'view', 'user_name' => '=HYPERLINK("http://evil")', 'conversation_number' => 7, 'customer_email' => 'a@example.test', 'created_at' => '2026-06-01 00:00:00', 'last_seen_at' => '2026-06-01 00:00:00']);
        AccessLog::create(['action' => 'view', 'user_name' => 'Other', 'conversation_number' => 8, 'customer_email' => 'b@example.test', 'created_at' => '2026-06-01 00:00:00', 'last_seen_at' => '2026-06-01 00:00:00']);
        \Auth::login($admin);

        $resp = $this->get('audit/log/csv', ['number' => '7']);
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertStringContainsString('text/csv', $resp->headers->get('Content-Type'));
        $body = $resp->getContent();
        $this->assertSame(Csv::BOM, substr($body, 0, 3));
        $lines = explode("\r\n", trim(substr($body, 3)));
        $this->assertCount(2, $lines);
        $this->assertStringStartsWith('view,"\'=HYPERLINK(""http://evil"")",', $lines[1]);
        $this->assertStringNotContainsString('Other', $body);

        $export = AccessLog::where('action', 'export')->firstOrFail();
        $this->assertSame((int) $admin->id, (int) $export->user_id);
        $this->assertSame('Access log CSV (1 rows)', $export->detail);
    }

    public function test_retention_csv_lists_eligible_and_is_logged()
    {
        $this->setYears(5);
        $mb = $this->makeMailbox();
        $old = $this->conv($mb, ['closed_at' => '2019-01-01 00:00:00', 'subject' => '+1 tax, "slip"']);
        $this->conv($mb, ['closed_at' => '2025-01-01 00:00:00', 'subject' => 'recent']);
        $shown = (int) \App\Conversation::find($old)->number;
        $admin = $this->admin();
        \Auth::login($admin);

        $resp = $this->get('audit/retention/csv');
        $this->assertSame(200, $resp->getStatusCode());
        $body = $resp->getContent();
        $this->assertStringContainsString(',' . $shown . ',"\'+1 tax, ""slip""",', $body);
        $this->assertStringNotContainsString('recent', $body);
        $this->assertSame('Retention report CSV, 5 years (1 rows)', AccessLog::where('action', 'export')->value('detail'));
    }

    public function test_log_page_filters_paginates_and_escapes()
    {
        config(['audit.per_page' => 2]);
        foreach ([1, 2, 3] as $n) {
            AccessLog::create(['action' => 'view', 'user_name' => '<script>alert(' . $n . ')</script>', 'conversation_id' => $n, 'conversation_number' => 300 + $n, 'customer_email' => 'x@example.test', 'created_at' => '2026-06-0' . $n . ' 10:00:00', 'last_seen_at' => '2026-06-0' . $n . ' 10:00:00']);
        }
        \Auth::login($this->admin());

        $html = $this->get('audit/log')->getContent();
        $this->assertStringContainsString('&lt;script&gt;alert(3)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(', $html);
        $this->assertStringContainsString('#303', $html);
        $this->assertStringNotContainsString('#301', $html);
        $this->assertStringContainsString('Rows: 3', $html);
        $this->assertStringContainsString('page=2', $html);

        $page2 = $this->get('audit/log', ['page' => 2])->getContent();
        $this->assertStringContainsString('#301', $page2);

        $filtered = $this->get('audit/log', ['number' => '302'])->getContent();
        $this->assertStringContainsString('#302', $filtered);
        $this->assertStringNotContainsString('#303', $filtered);
        $this->assertStringContainsString('Rows: 1', $filtered);
    }

    public function test_retention_page_escapes_mailbox_and_file_names()
    {
        $this->setYears(5);
        $mb = $this->makeMailbox();
        $mb->name = '<b>Box</b>';
        $mb->save();
        $c = $this->conv($mb, ['closed_at' => '2019-01-01 00:00:00']);
        $file = $this->fileFor($c, '2019-01-02 00:00:00');
        \DB::table('cf_files')->where('id', $file)->update(['label' => '<img src=x onerror=alert(1)>']);
        \Auth::login($this->admin());

        $html = $this->get('audit/retention')->getContent();
        $this->assertStringContainsString('&lt;b&gt;Box&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
    }

    public function test_opening_a_conversation_page_writes_one_row()
    {
        $mb = $this->makeMailbox();
        $c = $this->incoming($mb, $this->makeCustomer(), 'Hello');
        $u = $this->agent();
        $mb->users()->attach($u->id);
        \Auth::login($u);

        $resp = $this->get('conversation/' . $c->id, ['folder_id' => $c->folder_id]);
        $this->assertSame(200, $resp->getStatusCode());
        $this->get('conversation/' . $c->id, ['folder_id' => $c->folder_id]);

        $rows = AccessLog::where('conversation_id', $c->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame((int) $u->id, (int) $rows[0]->user_id);
        $this->assertSame(2, (int) $rows[0]->view_count);
    }

    public function test_user_without_mailbox_access_is_not_logged_as_viewing()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer(), 'Hello');
        \Auth::login($this->agent());
        $resp = $this->get('conversation/' . $c->id);
        $this->assertNotSame(200, $resp->getStatusCode());
        $this->assertSame(0, AccessLog::count());
    }

    /** Every parameter each route reads, sent as an array instead of a string. */
    public function test_array_parameters_never_cause_a_server_error()
    {
        $this->setYears(5);
        $a = $this->conv($this->makeMailbox(), ['closed_at' => '2019-01-01 00:00:00']);
        $plan = Retention::plan();
        AccessLog::create(['action' => 'view', 'user_name' => 'U', 'conversation_number' => 7, 'customer_email' => 'a@example.test', 'created_at' => '2026-06-01 00:00:00', 'last_seen_at' => '2026-06-01 00:00:00']);
        \Auth::login($this->admin());

        $gets = [
            'audit/log' => ['user', 'from', 'to', 'number', 'customer', 'action', 'page'],
            'audit/log/csv' => ['user', 'from', 'to', 'number', 'customer', 'action'],
            'audit/retention' => ['page'],
            'audit/retention/csv' => ['page'],
        ];
        foreach ($gets as $path => $params) {
            foreach ($params as $p) {
                $resp = $this->get($path, [$p => ['1', 'x']]);
                $this->assertLessThan(500, $resp->getStatusCode(), 'GET ' . $path . ' ' . $p . '[]');
            }
        }

        $good = ['phrase' => 'PURGE 1', 'expected_count' => '1', 'fingerprint' => $plan['fingerprint'], 'remove_access_log' => '1'];
        $posts = [
            'audit/log/settings' => ['log_retention_days' => '60'],
            'audit/retention/settings' => ['retention_years' => '6'],
            'audit/retention/purge' => $good,
        ];
        foreach ($posts as $path => $fields) {
            foreach (array_keys($fields) as $f) {
                $data = $fields;
                $data[$f] = [$fields[$f]];
                $resp = $this->post($path, $data);
                $this->assertLessThan(500, $resp->getStatusCode(), 'POST ' . $path . ' ' . $f . '[]');
            }
        }
        // Nothing an array smuggled in took effect, except the purge whose
        // only array field was the optional checkbox, which reads as off.
        $this->assertSame(5, Settings::retentionYears());
        $this->assertSame(400, Settings::logRetentionDays());
        $this->assertSame(1, Purge::count());
        $this->assertFalse(\DB::table('conversations')->where('id', $a)->exists());
        $this->assertNull(Purge::first()->log_rows_removed);
    }

    public function test_array_filters_are_dropped_not_guessed()
    {
        $f = \Modules\Audit\Services\AccessLogger::filters(['user' => ['1'], 'from' => ['2026-01-01'], 'to' => ['2026-01-01'], 'number' => ['5'], 'customer' => ['a@example.test'], 'action' => ['view']]);
        $this->assertSame([], $f);
        $this->assertSame(['user' => 3, 'number' => 5], \Modules\Audit\Services\AccessLogger::filters(['user' => '3', 'number' => '#5']));
    }

    public function test_purge_history_shows_interrupted_runs_and_skips()
    {
        Purge::start(['user_name' => 'Crashed Admin', 'years' => 5, 'requested_count' => 9, 'purged_count' => 4, 'created_at' => '2026-06-15 10:00:00', 'updated_at' => '2026-06-15 10:05:00']);
        $done = Purge::start(['user_name' => 'Careful Admin', 'years' => 5, 'requested_count' => 3, 'purged_count' => 0, 'created_at' => '2026-06-15 11:00:00']);
        Purge::progress($done->id, ['outcome' => 'done', 'purged_count' => 2, 'skipped_count' => 1, 'skipped_ids' => '42']);
        \Auth::login($this->admin());

        $html = $this->get('audit/retention')->getContent();
        $this->assertMatchesRegularExpression('#Crashed Admin.*?4 / 9.*?interrupted#s', $html);
        $this->assertMatchesRegularExpression('#Careful Admin.*?2 / 3.*?Skipped 1: no longer eligible\.#s', $html);
    }

    public function test_purge_form_offers_access_log_removal_off_by_default()
    {
        $this->setYears(5);
        $mb = $this->makeMailbox();
        $a = $this->conv($mb, ['closed_at' => '2019-01-01 00:00:00']);
        AccessLog::create(['action' => 'view', 'user_name' => 'U', 'conversation_id' => $a, 'conversation_number' => 7, 'customer_email' => 'a@example.test', 'created_at' => '2026-06-01 00:00:00', 'last_seen_at' => '2026-06-01 00:00:00']);
        \Auth::login($this->admin());

        $html = $this->get('audit/retention')->getContent();
        $this->assertTrue((bool) preg_match('/<input type="checkbox" name="remove_access_log"[^>]*>/', $html, $box));
        $this->assertStringNotContainsString('checked', $box[0]);
        preg_match('/name="fingerprint" value="([0-9a-f]{64})"/', $html, $m);

        $this->post('audit/retention/purge', ['phrase' => 'PURGE 1', 'expected_count' => '1', 'fingerprint' => $m[1], 'remove_access_log' => '1']);
        $this->assertFalse(\DB::table('conversations')->where('id', $a)->exists());
        $this->assertSame(0, AccessLog::where('conversation_id', $a)->count());
        $this->assertSame(1, (int) Purge::first()->log_rows_removed);
    }

    public function test_retention_page_markup_nonce_and_danger_zone()
    {
        $this->setYears(5);
        $mb = $this->makeMailbox();
        $this->conv($mb, ['closed_at' => '2019-01-01 00:00:00']);
        $this->conv($mb, ['closed_at' => '2019-02-01 00:00:00']);
        \Auth::login($this->admin());
        $html = $this->get('audit/retention')->getContent();
        $nonce = \Helper::cspNonceAttr();
        $this->assertStringContainsString('<style ' . $nonce . '>' . "\n.au {", $html);
        // The confirm button starts disabled; the phrase it waits for is the dry-run count.
        // The button is rendered enabled so the form still works without JavaScript (the server
        // alone decides, and requires the exact phrase, count and fingerprint). The script turns
        // it off on load and turns it on only while the typed phrase matches.
        $this->assertStringContainsString('id="au-purge"', $html);
        $this->assertStringNotContainsString('id="au-purge" disabled', $html);
        $this->assertStringContainsString('button.disabled = !match;', $html);
        $this->assertStringContainsString('data-phrase="PURGE 2"', $html);
        $this->assertStringContainsString('Delete 2 conversations for good', $html);
        $this->assertStringContainsString("var phrase = input.getAttribute('data-phrase');", $html);
        $this->assertStringContainsString('On: 5 years', $html);
    }

    public function test_purge_history_outcomes_are_badges_with_words_and_errors_are_escaped()
    {
        Purge::start(['user_name' => 'A', 'years' => 5, 'requested_count' => 2, 'purged_count' => 0, 'created_at' => '2026-06-15 10:00:00', 'updated_at' => '2026-06-15 10:05:00']);
        $failed = Purge::start(['user_name' => 'B', 'years' => 5, 'requested_count' => 2, 'purged_count' => 0, 'created_at' => '2026-06-15 11:00:00']);
        Purge::progress($failed->id, ['outcome' => 'failed', 'error' => '<img src=x onerror=alert(5)>']);
        $done = Purge::start(['user_name' => 'C', 'years' => 5, 'requested_count' => 1, 'purged_count' => 0, 'created_at' => '2026-06-15 12:00:00']);
        Purge::progress($done->id, ['outcome' => 'done', 'purged_count' => 1]);
        \Auth::login($this->admin());
        $html = $this->get('audit/retention')->getContent();
        $this->assertMatchesRegularExpression('#au-badge-warn"><i class="glyphicon glyphicon-pause" aria-hidden="true"></i>interrupted<#', $html);
        $this->assertMatchesRegularExpression('#au-badge-danger"><i class="glyphicon glyphicon-remove" aria-hidden="true"></i>failed<#', $html);
        $this->assertMatchesRegularExpression('#au-badge-ok"><i class="glyphicon glyphicon-ok" aria-hidden="true"></i>done<#', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(5)&gt;', $html);
    }

    public function test_access_log_user_chip_and_times_are_escaped()
    {
        AccessLog::create(['action' => 'view', 'user_name' => '<i>Eve</i> Smith', 'conversation_id' => 1, 'conversation_number' => 7, 'customer_email' => 'a@example.test', 'created_at' => '2026-06-01 09:30:00', 'last_seen_at' => '2026-06-01 09:30:00']);
        \Auth::login($this->admin());
        $html = $this->get('audit/log')->getContent();
        $this->assertStringNotContainsString('<i>Eve</i>', $html);
        $this->assertStringContainsString('aria-hidden="true">&lt;S</span>', $html, 'initials are escaped too');
        $this->assertStringContainsString('<span class="au-user-name">&lt;i&gt;Eve&lt;/i&gt; Smith</span>', $html);
        $this->assertStringContainsString('title="2026-06-01 09:30"', $html, 'exact time on hover');
        $this->assertStringContainsString('<style ' . \Helper::cspNonceAttr() . '>' . "\n.au {", $html);

        $none = $this->get('audit/log', ['customer' => 'nobody@example.test'])->getContent();
        $this->assertStringContainsString('No rows match.', $none);
        $this->assertStringContainsString('Clear filters', $none);
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\FileReportsTestCase;

/**
 * The three client file reports as pages: who may open them, the tabs,
 * parameters in the wrong shape, nonces and the CSV route whitelist.
 */
class FileReportsPagesTest extends FileReportsTestCase
{
    const NEW = ['stages', 'capacity', 'duedates'];

    private function seed()
    {
        $this->stages();
        $u = $this->makeUser(false, 'Ann');
        $f = $this->file('Prep', ['owner' => $u, 'due' => '2026-06-12']);
        $this->visit($f, 'Intake', '2026-06-02 00:00:00', '2026-06-04 00:00:00', $u);
        $this->visit($f, 'Prep', '2026-06-04 00:00:00');
        return $u;
    }

    public function test_admin_only_reports_are_403_for_agents_and_restricted_users()
    {
        $mb = $this->makeMailbox();
        $restricted = $this->agent([$mb]);
        $restricted->addPermission(\App\User::PERM_ONLY_ASSIGNED_TICKETS);
        foreach ([$this->agent([$mb]), $restricted->fresh()] as $u) {
            \Auth::login($u);
            foreach (['stages', 'capacity'] as $r) {
                $this->assertSame(403, $this->status(function () use ($r) {
                    $this->ctl()->show($this->get(), $r);
                }), "show $r");
                $this->assertSame(403, $this->status(function () use ($r) {
                    $this->ctl()->csv($this->get(), $r);
                }), "csv $r");
            }
            $this->assertSame(200, $this->status(function () {
                $this->ctl()->show($this->get(), 'duedates')->render();
            }));
        }
    }

    public function test_tabs_for_admins_and_agents()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->agent([$mb]));
        $html = $this->ctl()->show($this->get(), 'volume')->render();
        $this->assertStringContainsString('>Due dates</a>', $html);
        $this->assertStringNotContainsString('>Time in stages</a>', $html);
        $this->assertStringNotContainsString('>Capacity by person</a>', $html);

        \Auth::login($this->admin());
        $view = $this->ctl()->show($this->get(), 'duedates');
        $this->assertSame(['volume', 'response', 'workload', 'customers', 'clientfiles', 'stages', 'capacity', 'duedates'], array_keys($view->getData()['tabs']));
        $this->assertMatchesRegularExpression('#<li class="active"><a href="[^"]*/reports/duedates[^"]*"\s+aria-current="page"\s*>Due dates</a>#', $view->render());
    }

    public function test_routes_whitelist_the_new_reports_for_page_and_csv()
    {
        foreach (['reports.show', 'reports.csv'] as $name) {
            $route = \Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            foreach (self::NEW as $r) {
                $this->assertSame(1, preg_match('/^(' . $route->wheres['report'] . ')$/', $r), "$name $r");
            }
            $this->assertSame(0, preg_match('/^(' . $route->wheres['report'] . ')$/', 'duedates2'), $name);
        }
    }

    public function test_array_parameters_never_break_the_new_reports()
    {
        $this->seed();
        \Auth::login($this->admin());
        foreach (['preset', 'from', 'to', 'mailbox', 'stage', 'part', 'stuck_days'] as $p) {
            foreach (self::NEW as $r) {
                $q = [$p => ['1', 'x' => ['y']]];
                $this->assertStringContainsString('Reports', $this->ctl()->show($this->get($q), $r)->render(), "$r $p");
                $this->assertSame(200, $this->ctl()->csv($this->get($q), $r)->getStatusCode(), "$r csv $p");
            }
        }
    }

    public function test_inline_style_has_the_nonce_and_the_new_reports_add_no_unnonced_tags()
    {
        $this->seed();
        \Auth::login($this->admin());
        $nonce = \Helper::cspNonceAttr();
        foreach (self::NEW as $r) {
            $html = $this->ctl()->show($this->get(['preset' => 'custom', 'from' => '2026-06-01', 'to' => '2026-06-14']), $r)->render();
            $this->assertStringContainsString('<style ' . $nonce . '>' . "\n.rp {", $html, $r);
            $body = substr($html, strpos($html, '<div class="rp-body">'));
            $body = substr($body, 0, strpos($body, '</section>' . "\n" . '    <p class="rp-foot">') ?: strlen($body));
            preg_match_all('/<(script|style)\b[^>]*>/', $body, $m);
            foreach ($m[0] as $tag) {
                $this->assertStringContainsString('nonce=', $tag, $r);
            }
        }
    }

    public function test_csv_buttons_and_print_button_on_each_new_report()
    {
        $this->seed();
        \Auth::login($this->admin());
        $labels = ['stages' => ['Download time in stages (CSV)'], 'capacity' => ['Download capacity (CSV)', 'Download weeks (CSV)'], 'duedates' => ['Download counts by stage (CSV)', 'Download urgent files (CSV)']];
        foreach ($labels as $r => $want) {
            $html = $this->ctl()->show($this->get(), $r)->render();
            foreach ($want as $w) {
                $this->assertStringContainsString($w, $html, $r);
            }
            $this->assertStringContainsString('id="rp-print"', $html, $r);
            $this->assertStringContainsString('/reports/' . $r . '/csv', $html, $r);
        }
    }

    public function test_existing_reports_are_unchanged_by_the_new_tables()
    {
        $this->seed();
        $mb = $this->makeMailbox();
        $admin = $this->admin();
        $c = $this->conv($mb, '2026-06-10 09:00:00', ['closed_at' => '2026-06-11 09:00:00']);
        $this->reply($c, $admin, '2026-06-10 10:30:00');
        \Auth::login($admin);
        $s = $this->ctl()->show($this->get(), 'volume')->getData()['summary'];
        $this->assertSame(['created' => 1, 'closed' => 1, 'median_first_reply' => 1.5, 'replied' => 1, 'awaiting' => 0], $s);
        $cf = $this->svc->clientFiles($this->filters($admin));
        $this->assertSame(1, $cf['open_files']);
    }
}

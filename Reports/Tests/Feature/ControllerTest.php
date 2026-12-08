<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ControllerTest extends TestCase
{
    private function status(callable $fn)
    {
        try {
            $fn();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        return 200;
    }

    public function test_admin_only_reports_are_forbidden_to_agents()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->agent([$mb]));
        foreach (['workload', 'clientfiles'] as $r) {
            $this->assertSame(403, $this->status(function () use ($r) {
                $this->ctl()->show($this->get(), $r);
            }), "show $r");
            $this->assertSame(403, $this->status(function () use ($r) {
                $this->ctl()->csv($this->get(), $r);
            }), "csv $r");
        }
        foreach (['volume', 'response', 'customers'] as $r) {
            $this->assertSame(200, $this->status(function () use ($r) {
                $this->ctl()->show($this->get(), $r)->render();
            }), "show $r");
        }
    }

    public function test_unknown_report_is_404()
    {
        \Auth::login($this->admin());
        $this->assertSame(404, $this->status(function () {
            $this->ctl()->show($this->get(), 'secrets');
        }));
        $this->assertSame(404, $this->status(function () {
            $this->ctl()->csv($this->get(), '../volume');
        }));
    }

    public function test_agent_tabs_hide_admin_reports()
    {
        $mb = $this->makeMailbox();
        \Auth::login($this->agent([$mb]));
        $tabs = $this->ctl()->show($this->get(), 'volume')->getData()['tabs'];
        $this->assertSame(['volume', 'response', 'customers', 'duedates'], array_keys($tabs));

        \Auth::login($this->admin());
        $tabs = $this->ctl()->show($this->get(), 'volume')->getData()['tabs'];
        $this->assertSame(['volume', 'response', 'workload', 'customers', 'clientfiles', 'stages', 'capacity', 'duedates'], array_keys($tabs));
    }

    public function test_every_report_renders_for_admin()
    {
        $mb = $this->makeMailbox();
        $admin = $this->admin();
        $c = $this->conv($mb, '2026-06-10 09:00:00', ['customer' => $this->makeCustomer(), 'closed_at' => '2026-06-11 09:00:00']);
        $this->reply($c, $admin, '2026-06-10 10:30:00');
        \Auth::login($admin);

        $html = $this->ctl()->index($this->get())->render();
        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('1 created', str_replace(['<strong>', '</strong>'], '', $html));

        $html = $this->ctl()->show($this->get(), 'response')->render();
        $this->assertStringContainsString('1.50 h', $html);

        foreach (['workload', 'customers', 'clientfiles'] as $r) {
            $html = $this->ctl()->show($this->get(), $r)->render();
            $this->assertStringContainsString('Download', $html, $r);
        }
    }

    public function test_names_are_escaped_in_html()
    {
        $mb = $this->makeMailbox();
        // Core strips tags from names it saves; imported data may not be clean, so write raw.
        \DB::table('mailboxes')->where('id', $mb->id)->update(['name' => '<i>Box</i> & Co']);
        $evil = $this->makeCustomer();
        \DB::table('customers')->where('id', $evil->id)->update(['first_name' => '<script>alert(1)</script>', 'last_name' => '']);
        $this->conv($mb, '2026-06-10 09:00:00', ['customer' => $evil]);
        \Auth::login($this->admin());

        $html = $this->ctl()->show($this->get(['mailbox' => $mb->id]), 'customers')->render();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<i>Box</i>', $html);
        $this->assertStringContainsString('&lt;i&gt;Box&lt;/i&gt; &amp; Co', $html);
    }

    public function test_csv_response_headers_and_volume_rows()
    {
        $mb = $this->makeMailbox();
        $this->conv($mb, '2026-06-14 09:00:00', ['closed_at' => '2026-06-15 09:00:00']);
        \Auth::login($this->admin());

        $res = $this->ctl()->csv($this->get(['preset' => '7d', 'mailbox' => $mb->id]), 'volume');
        $this->assertSame('text/csv; charset=UTF-8', $res->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="report-volume-2026-06-09-to-2026-06-15.csv"', $res->headers->get('Content-Disposition'));
        $lines = explode("\r\n", trim($this->csvBody($res)));
        $this->assertSame('Date,Created,Closed', $lines[0]);
        $this->assertCount(8, $lines);
        $this->assertSame('2026-06-14,1,0', $lines[6]);
        $this->assertSame('2026-06-15,0,1', $lines[7]);
    }

    public function test_csv_neutralises_formulas_in_customer_names()
    {
        $mb = $this->makeMailbox();
        $c = \App\Customer::create('formula@example.test', ['first_name' => '=HYPERLINK("http://bad","x")', 'last_name' => '']);
        $this->conv($mb, '2026-06-10 09:00:00', ['customer' => $c]);
        \Auth::login($this->admin());

        $body = $this->csvBody($this->ctl()->csv($this->get(['mailbox' => $mb->id]), 'customers'));
        $lines = explode("\r\n", trim($body));
        $this->assertSame('Customer,Email,Conversations', $lines[0]);
        $this->assertSame('"\'=HYPERLINK(""http://bad"",""x"")",formula@example.test,1', $lines[1]);
    }

    public function test_response_and_workload_csv()
    {
        $mb = $this->makeMailbox();
        $admin = $this->makeUser(true, '@Admin');
        $c = $this->conv($mb, '2026-06-10 09:00:00', ['closed_at' => '2026-06-10 15:00:00', 'closed_by' => $admin->id]);
        $this->reply($c, $admin, '2026-06-10 09:30:00');
        \Auth::login($admin);
        $q = ['mailbox' => $mb->id];

        $body = $this->csvBody($this->ctl()->csv($this->get($q), 'response'));
        $this->assertSame("Metric,Hours,Conversations\r\n"
            . "\"Time to first reply, median\",0.5,1\r\n"
            . "\"Time to first reply, 90th percentile\",0.5,1\r\n"
            . "Awaiting first reply,,0\r\n"
            . "\"Time to close, median\",6,1\r\n", $body);

        $body = $this->csvBody($this->ctl()->csv($this->get($q), 'workload'));
        $this->assertStringContainsString("'@Admin Test," . $admin->email . ",0,1,1\r\n", $body);
    }

    public function test_menu_item_is_added()
    {
        ob_start();
        \Eventy::action('menu.append');
        $html = ob_get_clean();
        $this->assertStringContainsString('>Reports</a>', $html);
        $this->assertStringContainsString('/reports"', $html);
    }
}

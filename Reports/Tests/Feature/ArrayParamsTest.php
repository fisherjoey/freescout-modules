<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\TestCase;

/**
 * Query parameters sent as arrays (preset[]=1) must fall back to the defaults,
 * not raise "Array to string conversion" and a 500.
 */
class ArrayParamsTest extends TestCase
{
    const PARAMS = ['preset', 'from', 'to', 'mailbox', 'stuck_days', 'part'];

    public function test_each_array_parameter_falls_back_to_its_default()
    {
        $mb = $this->makeMailbox();
        $u = $this->agent([$mb]);
        foreach (self::PARAMS as $p) {
            $f = $this->filters($u, ['preset' => 'custom', 'from' => '2026-06-01', 'to' => '2026-06-05', $p => ['1']]);
            if (in_array($p, ['preset', 'from', 'to'], true)) {
                $this->assertSame('30d', $f->preset, $p);
            } else {
                $this->assertSame('custom', $f->preset, $p);
            }
            $this->assertNull($f->mailboxId, $p);
            $this->assertSame([$mb->id], $f->mailboxIds, $p);
            $this->assertSame(5, $f->stuckDays, $p);
        }
        $f = $this->filters($u, ['preset' => ['custom' => 'custom']]);
        $this->assertSame('30d', $f->preset);
        $this->assertFalse($f->invalidDates);
    }

    public function test_pages_and_csvs_render_with_array_parameters()
    {
        $mb = $this->makeMailbox();
        $this->conv($mb, '2026-06-10 09:00:00', ['customer' => $this->makeCustomer()]);
        \Auth::login($this->admin());
        foreach (self::PARAMS as $p) {
            foreach (['volume', 'response', 'workload', 'customers', 'clientfiles'] as $report) {
                $q = [$p => ['1', 'x' => ['y']]];
                $html = $this->ctl()->show($this->get($q), $report)->render();
                $this->assertStringContainsString('Reports', $html, "$report $p");
                if ($report === 'clientfiles' && !$this->svc->clientFilesAvailable()) {
                    continue;
                }
                $res = $this->ctl()->csv($this->get($q), $report);
                $this->assertSame(200, $res->getStatusCode(), "$report csv $p");
            }
        }
    }

    public function test_array_part_parameter_gives_the_default_clientfiles_csv()
    {
        $this->svc->setClientFilesAvailable(true);
        if (!\Schema::hasTable('cf_files')) {
            $this->markTestSkipped('ClientFiles tables are not in the test database.');
        }
        \Auth::login($this->admin());
        $res = $this->ctl()->csv($this->get(['part' => ['stuck']]), 'clientfiles');
        $this->assertStringContainsString('report-client-files-', $res->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('stuck', $res->headers->get('Content-Disposition'));
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\TestCase;

/**
 * The ClientFiles tables are optional. These tests use them directly through
 * the query builder when the test database has them, and use the service's
 * injectable table check for the "not installed" branch.
 */
class ClientFilesReportTest extends TestCase
{
    private $stages = [];

    private function requireTables()
    {
        if (!\Schema::hasTable('cf_files') || !\Schema::hasTable('cf_stages')) {
            $this->markTestSkipped('ClientFiles tables are not in the test database.');
        }
        \DB::table('cf_stages')->delete();
        \DB::table('cf_files')->delete();
        foreach (['Intake' => 0, 'Prep' => 0, 'Complete' => 1] as $name => $final) {
            $this->stages[$name] = \DB::table('cf_stages')->insertGetId([
                'name' => $name, 'position' => count($this->stages) + 1, 'is_final' => $final,
                'created_at' => self::NOW, 'updated_at' => self::NOW,
            ]);
        }
    }

    private function file($stage, $changedAt, array $o = [])
    {
        $customer = $o['customer'] ?? $this->makeCustomer();
        return \DB::table('cf_files')->insertGetId([
            'customer_id' => $customer->id,
            'label' => $o['label'] ?? '2026 file',
            'stage_id' => $this->stages[$stage],
            'owner_user_id' => $o['owner'] ?? null,
            'closed_at' => $o['closed_at'] ?? null,
            'stage_changed_at' => $changedAt,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ]);
    }

    private function fixture()
    {
        $this->requireTables();
        $owner = $this->makeUser(false, 'Olive');
        $this->file('Intake', '2026-06-14 12:00:00');                                      // 1 day
        $this->file('Intake', '2026-06-05 12:00:00', ['label' => 'Old one', 'owner' => $owner->id]); // 10 days
        $this->file('Prep', '2026-06-10 12:00:00', ['label' => 'Exactly five']);        // 5 days
        $this->file('Prep', '2026-06-10 12:00:01', ['label' => 'Just under five']);     // 4 days 23:59:59
        $this->file('Complete', '2026-06-01 00:00:00', ['closed_at' => '2026-06-01 00:00:00']); // closed
        return $owner;
    }

    public function test_files_per_stage_and_average_days()
    {
        $this->fixture();
        $r = $this->svc->clientFiles($this->filters($this->admin()));

        $this->assertSame([
            ['stage_id' => $this->stages['Intake'], 'stage' => 'Intake', 'open_files' => 2, 'avg_days' => 5.5],
            ['stage_id' => $this->stages['Prep'], 'stage' => 'Prep', 'open_files' => 2, 'avg_days' => 5.0],
            ['stage_id' => $this->stages['Complete'], 'stage' => 'Complete', 'open_files' => 0, 'avg_days' => null],
        ], $r['stages']);
        $this->assertSame(4, $r['open_files']);
    }

    public function test_stuck_files_default_threshold_is_five_days_inclusive()
    {
        $owner = $this->fixture();
        $r = $this->svc->clientFiles($this->filters($this->admin()));

        $this->assertSame(5, $r['stuck_days']);
        $this->assertSame(['Old one', 'Exactly five'], array_column($r['stuck'], 'label'));
        $this->assertSame([10, 5], array_column($r['stuck'], 'days'));
        $this->assertSame($owner->getFullName(), $r['stuck'][0]['owner']);
        $this->assertSame('', $r['stuck'][1]['owner']);
    }

    public function test_stuck_threshold_comes_from_query_parameter()
    {
        $this->fixture();
        $r = $this->svc->clientFiles($this->filters($this->admin(), ['stuck_days' => '6']));
        $this->assertSame(['Old one'], array_column($r['stuck'], 'label'));
        $r = $this->svc->clientFiles($this->filters($this->admin(), ['stuck_days' => '1']));
        $this->assertCount(4, $r['stuck']);
    }

    public function test_not_installed_returns_null_and_page_says_so()
    {
        $this->svc->setClientFilesAvailable(false);
        $admin = $this->admin();
        $this->assertNull($this->svc->clientFiles($this->filters($admin)));

        \Auth::login($admin);
        $view = $this->ctl()->show($this->get(), 'clientfiles');
        $this->assertSame(['unavailable' => true], $view->getData()['data']);
        $this->assertStringContainsString('Client Files module is not installed', $view->render());
    }

    public function test_not_installed_csv_is_404()
    {
        $this->svc->setClientFilesAvailable(false);
        \Auth::login($this->admin());
        try {
            $this->ctl()->csv($this->get(), 'clientfiles');
            $this->fail('Expected 404');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_table_check_detects_the_real_tables()
    {
        $this->assertSame(
            \Schema::hasTable('cf_files') && \Schema::hasTable('cf_stages'),
            (new \Modules\Reports\Services\ReportService())->clientFilesAvailable()
        );
        $this->assertTrue((new \Modules\Reports\Services\ReportService())->setClientFilesAvailable(true)->clientFilesAvailable());
    }

    public function test_csv_exports_stages_and_stuck_files()
    {
        $this->fixture();
        \Auth::login($this->admin());
        $body = $this->csvBody($this->ctl()->csv($this->get(), 'clientfiles'));
        $this->assertSame("Stage,Open files,Average days in stage\r\nIntake,2,5.5\r\nPrep,2,5\r\nComplete,0,\r\n", $body);

        $body = $this->csvBody($this->ctl()->csv($this->get(['part' => 'stuck']), 'clientfiles'));
        $lines = explode("\r\n", trim($body));
        $this->assertSame('File,Customer,Stage,Owner,Days in stage', $lines[0]);
        $this->assertCount(3, $lines);
        $this->assertStringStartsWith('Old one,', $lines[1]);
        $this->assertStringEndsWith(',Intake,Olive Test,10', $lines[1]);
    }

    public function test_page_shows_chips_and_escapes_file_labels()
    {
        $this->requireTables();
        $this->file('Intake', '2026-06-05 12:00:00', ['label' => '<b>Bold</b> return']); // 10 days, twice the limit
        $this->file('Prep', '2026-06-09 12:00:00', ['label' => 'Six days']);
        \Auth::login($this->admin());
        $html = $this->ctl()->show($this->get(), 'clientfiles')->render();
        $this->assertStringNotContainsString('<b>Bold</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt; return', $html);
        // Twice the limit or more: danger chip with an icon and words, never colour alone.
        $this->assertMatchesRegularExpression('#rp-chip-danger.*?glyphicon-warning-sign.*?10 days.*?twice the limit or more#s', $html);
        $this->assertMatchesRegularExpression('#rp-chip-warn">6 days<#', $html);
        $this->assertStringContainsString('Unassigned', $html);
        $this->assertStringContainsString('Download stuck files (CSV)', $html);
    }
}

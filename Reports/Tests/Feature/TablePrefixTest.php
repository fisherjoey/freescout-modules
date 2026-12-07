<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Carbon\Carbon;
use Modules\Reports\Tests\TestCase;

/**
 * FreeScout can run with a table prefix (DB_TABLE_PREFIX). Laravel prefixes
 * table names and aliases it builds itself, so any raw SQL fragment that names
 * a column by hand must be prefixed too.
 *
 * This test creates real prefixed copies of the tables it needs. CREATE TABLE
 * ends the harness transaction (MySQL commits on DDL), so the test manages the
 * transaction itself and drops the copies afterwards.
 */
class TablePrefixTest extends TestCase
{
    const PREFIX = 'rptpfx_';

    private $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        \DB::rollBack();
        // Copy every table: core model observers touch tables the reports never read.
        $tables = array_map(function ($row) {
            return array_values((array) $row)[0];
        }, \DB::select('SHOW TABLES'));
        foreach ($tables as $t) {
            if (strpos($t, self::PREFIX) === 0) {
                \DB::statement('DROP TABLE IF EXISTS `' . $t . '`');
                continue;
            }
            \DB::statement('CREATE TABLE `' . self::PREFIX . $t . '` LIKE `' . $t . '`');
            $this->created[] = self::PREFIX . $t;
        }
        \DB::connection()->setTablePrefix(self::PREFIX);
        \DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        \DB::rollBack();
        \DB::connection()->setTablePrefix('');
        foreach ($this->created as $t) {
            \DB::statement('DROP TABLE IF EXISTS ' . $t);
        }
        \DB::beginTransaction();
        parent::tearDown();
    }

    public function test_every_report_works_with_a_table_prefix()
    {
        $this->assertSame(self::PREFIX, \DB::getTablePrefix());
        $mb = $this->makeMailbox();
        $admin = $this->admin();
        $cust = $this->makeCustomer();
        $c = $this->conv($mb, '2026-06-10 09:00:00', ['customer' => $cust, 'closed_at' => '2026-06-10 15:00:00', 'closed_by' => $admin->id, 'user_id' => $admin->id]);
        $this->reply($c, $admin, '2026-06-10 10:30:00');
        $this->assertSame(1, \DB::table('conversations')->count());
        $this->assertSame(0, \DB::connection()->table(\DB::raw('conversations'))->count(), 'unprefixed table must be untouched');

        $f = $this->range($admin, '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]);

        $v = $this->svc->volume($f);
        $this->assertSame([1, 1], [$v['total_created'], $v['total_closed']]);

        $r = $this->svc->responseTimes($f);
        $this->assertSame(1.5, $r['first_reply']['median_hours']);
        $this->assertSame(6.0, $r['close']['median_hours']);

        $w = collect($this->svc->workload($f))->keyBy('user_id')[$admin->id];
        $this->assertSame([0, 1, 1], [$w['assigned'], $w['replies'], $w['closed']]);

        $b = $this->svc->busiestCustomers($f);
        $this->assertSame([[$cust->id, 1]], array_map(function ($r) {
            return [$r['customer_id'], $r['conversations']];
        }, $b));

        if (!in_array(self::PREFIX . 'cf_files', $this->created, true)) {
            return;
        }
        $this->assertTrue($this->svc->clientFilesAvailable());
        $stage = \DB::table('cf_stages')->insertGetId(['name' => 'Prep', 'position' => 1, 'created_at' => self::NOW, 'updated_at' => self::NOW]);
        $row = ['customer_id' => $cust->id, 'label' => 'Prefixed file', 'stage_id' => $stage, 'owner_user_id' => $admin->id,
                'created_at' => '2026-06-05 12:00:00', 'updated_at' => '2026-06-05 12:00:00'];
        if (\Schema::hasColumn('cf_files', 'stage_changed_at')) {
            $row['stage_changed_at'] = '2026-06-08 12:00:00';
        }
        \DB::table('cf_files')->insert($row);
        $cf = $this->svc->clientFiles($this->filters($admin, ['stuck_days' => '2']));
        $days = isset($row['stage_changed_at']) ? 7 : 10;
        $this->assertSame([['stage_id' => $stage, 'stage' => 'Prep', 'open_files' => 1, 'avg_days' => (float) $days]], $cf['stages']);
        $this->assertSame(['Prefixed file'], array_column($cf['stuck'], 'label'));
        $this->assertSame([$days], array_column($cf['stuck'], 'days'));
        $this->assertSame([$admin->getFullName()], array_column($cf['stuck'], 'owner'));
    }
}

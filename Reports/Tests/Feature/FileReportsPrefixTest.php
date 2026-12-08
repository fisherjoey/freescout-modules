<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\FileReportsTestCase;

/**
 * The three client file reports with a table prefix (DB_TABLE_PREFIX), on
 * real prefixed copies of every table. Same approach as TablePrefixTest.
 */
class FileReportsPrefixTest extends FileReportsTestCase
{
    const PREFIX = 'rpfpfx_';

    private $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        \DB::rollBack();
        $tables = array_map(function ($row) {
            return array_values((array) $row)[0];
        }, \DB::select('SHOW TABLES'));
        foreach ($tables as $t) {
            if (strpos($t, 'rp') === 0 && strpos($t, 'pfx_') !== false) {
                continue;
            }
            \DB::statement('DROP TABLE IF EXISTS `' . self::PREFIX . $t . '`');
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

    public function test_new_reports_work_with_a_table_prefix_for_admins()
    {
        $this->assertSame(self::PREFIX, \DB::getTablePrefix());
        $this->stages();
        $ann = $this->makeUser(false, 'Ann');
        $f = $this->file('Prep', ['owner' => $ann, 'due' => '2026-06-12', 'changed_at' => '2026-06-13 12:00:00']);
        $this->visit($f, 'Intake', '2026-06-02 00:00:00', '2026-06-05 00:00:00', $ann);
        $this->visit($f, 'Prep', '2026-06-05 00:00:00');
        $done = $this->file('Complete', ['closed_at' => '2026-06-09 00:00:00']);
        $this->visit($done, 'Intake', '2026-06-01 00:00:00', '2026-06-09 00:00:00', $ann);
        $this->visit($done, 'Complete', '2026-06-09 00:00:00');
        $this->assertSame(0, \DB::connection()->table(\DB::raw('cf_stage_history'))->count(), 'unprefixed table must be untouched');

        $admin = $this->admin();
        $range = $this->range($admin, '2026-06-01', '2026-06-14');
        $t = $this->svc->timeInStages($range);
        $this->assertSame([2, 5.5, 8.0], [$t['stages'][0]['visits'], $t['stages'][0]['median_days'], $t['stages'][0]['p90_days']]);
        $this->assertSame(['files' => 1, 'median_days' => 8.0], $t['completed']);

        $c = $this->svc->capacity($range);
        $row = collect($c['rows'])->keyBy('user_id')[$ann->id];
        $this->assertSame([1, 1, 0, 2.0, 1, 2, 5.5], [$row['open'], $row['late'], $row['due_soon'], $row['avg_stage_days'], $row['completed'], $row['stages_done'], $row['median_stage_days']]);
        $this->assertSame(1, $c['peak']['total']);

        $mb = $this->makeMailbox();
        $this->link($f, $this->conv($mb, '2026-06-01 09:00:00'));
        $d = $this->svc->dueDates($this->filters($admin, ['mailbox' => (string) $mb->id]), $admin);
        $this->assertSame(1, $d['totals']['late']);
        $this->assertSame([-3], array_column($d['urgent'], 'days'));
    }

    public function test_due_dates_for_an_agent_with_a_table_prefix()
    {
        $this->stages();
        $mb = $this->makeMailbox();
        $agent = $this->agent([$mb]);
        $f = $this->file('Prep', ['due' => '2026-06-12']);
        $this->link($f, $this->conv($mb, '2026-06-01 09:00:00'));
        $this->file('Prep', ['due' => '2026-06-12']);  // no conversations: admins only
        $d = $this->svc->dueDates($this->filters($agent), $agent);
        $this->assertSame(1, $d['open_files']);
    }
}

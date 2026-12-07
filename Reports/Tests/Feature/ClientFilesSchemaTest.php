<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Services\ReportService;
use Modules\Reports\Tests\TestCase;

/**
 * The Client files report reads another module's tables. When their columns
 * are not what it expects it must degrade, not fatal. The column listing is
 * injected (setClientFilesColumns) because dropping a real column would end
 * the test transaction.
 */
class ClientFilesSchemaTest extends TestCase
{
    private function requireTables()
    {
        if (!\Schema::hasTable('cf_files') || !\Schema::hasTable('cf_stages')) {
            $this->markTestSkipped('ClientFiles tables are not in the test database.');
        }
        \DB::table('cf_files')->delete();
        \DB::table('cf_stages')->delete();
    }

    /** The real column listing, less some columns. */
    private function without(array $drop)
    {
        $cols = [];
        foreach (['cf_files', 'cf_stages'] as $t) {
            $cols[$t] = array_values(array_filter(\Schema::getColumnListing($t), function ($c) use ($t, $drop) {
                return !in_array($t . '.' . $c, $drop, true);
            }));
        }
        return $cols;
    }

    private function seedFile($owner)
    {
        $stage = \DB::table('cf_stages')->insertGetId(['name' => 'Prep', 'position' => 1, 'created_at' => self::NOW, 'updated_at' => self::NOW]);
        $row = ['customer_id' => $this->makeCustomer()->id, 'label' => 'Old file', 'stage_id' => $stage,
                'owner_user_id' => $owner->id, 'created_at' => '2026-06-01 12:00:00', 'updated_at' => '2026-06-01 12:00:00'];
        if (\Schema::hasColumn('cf_files', 'stage_changed_at')) {
            $row['stage_changed_at'] = '2026-06-10 12:00:00';
        }
        \DB::table('cf_files')->insert($row);
        return $stage;
    }

    /** Runs $fn with the query log on and returns the SQL it sent. */
    private function sql(callable $fn)
    {
        \DB::flushQueryLog();
        \DB::enableQueryLog();
        $fn();
        $sql = implode("\n", array_column(\DB::getQueryLog(), 'query'));
        \DB::disableQueryLog();
        return $sql;
    }

    public function test_real_schema_has_every_required_column()
    {
        $this->requireTables();
        $this->assertSame([], (new ReportService())->clientFilesMissingColumns());
    }

    public function test_missing_owner_column_leaves_owner_blank_and_never_queries_it()
    {
        $this->requireTables();
        $owner = $this->makeUser(false, 'Olive');
        $this->seedFile($owner);
        $this->svc->setClientFilesColumns($this->without(['cf_files.owner_user_id']));

        $r = null;
        $sql = $this->sql(function () use (&$r) {
            $r = $this->svc->clientFiles($this->filters($this->admin()));
        });
        $this->assertStringNotContainsString('owner_user_id', $sql);
        $this->assertSame(['Old file'], array_column($r['stuck'], 'label'));
        $this->assertSame([''], array_column($r['stuck'], 'owner'));
        $this->assertFalse($r['has_owner']);

        \Auth::login($this->admin());
        $html = $this->ctl()->show($this->get(), 'clientfiles')->render();
        $this->assertStringContainsString('cf_files.owner_user_id', $html);
        $this->assertStringNotContainsString('Olive', $html);
    }

    public function test_missing_stage_changed_at_falls_back_to_created_at()
    {
        $this->requireTables();
        $this->seedFile($this->makeUser());
        $this->svc->setClientFilesColumns($this->without(['cf_files.stage_changed_at']));

        $r = null;
        $sql = $this->sql(function () use (&$r) {
            $r = $this->svc->clientFiles($this->filters($this->admin()));
        });
        $this->assertStringNotContainsString('stage_changed_at', $sql);
        $this->assertSame([14], array_column($r['stuck'], 'days'));   // from created_at, 2026-06-01 12:00
        $this->assertSame(14.0, $r['stages'][0]['avg_days']);
    }

    public function test_missing_required_column_degrades_with_a_message()
    {
        foreach (['cf_files.closed_at', 'cf_files.stage_id', 'cf_stages.position', 'cf_stages.name'] as $col) {
            $this->requireTables();
            $this->svc->setClientFilesColumns($this->without([$col]));
            $r = null;
            $sql = $this->sql(function () use (&$r) {
                $r = $this->svc->clientFiles($this->filters($this->admin()));
            });
            $this->assertSame(['missing' => [$col]], $r, $col);
            $this->assertStringNotContainsString('cf_', $sql, $col);

            \Auth::login($this->admin());
            $html = $this->ctl()->show($this->get(), 'clientfiles')->render();
            $this->assertStringContainsString('do not have the columns this report needs', $html, $col);
            $this->assertStringContainsString(e($col), $html, $col);
            try {
                $this->ctl()->csv($this->get(), 'clientfiles');
                $this->fail("Expected 404 for $col");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
    }

    public function test_missing_tables_never_look_at_columns()
    {
        $this->svc->setClientFilesAvailable(false)->setClientFilesColumns(['cf_files' => [], 'cf_stages' => []]);
        $this->assertNull($this->svc->clientFiles($this->filters($this->admin())));
    }
}

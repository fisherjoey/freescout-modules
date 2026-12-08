<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests;

/**
 * Base for the Time in stages, Capacity by person and Due dates tests.
 *
 * Those reports read cf_files.due_date and cf_stage_history, which come with
 * Client Files 0.4.0. When the test database was migrated with an older
 * Client Files, this creates them (with the structure Client Files agreed to)
 * once, before any test transaction starts: DDL would end the transaction.
 * If Client Files' own migration created them, they are left as they are.
 */
abstract class FileReportsTestCase extends TestCase
{
    /** @var int[] stage name => id */
    protected $st = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!\Schema::hasTable('cf_files') || !\Schema::hasTable('cf_stages')) {
            return;
        }
        if (!\Schema::hasColumn('cf_files', 'due_date')) {
            \Schema::table('cf_files', function ($t) {
                $t->date('due_date')->nullable();
            });
        }
        if (!\Schema::hasTable('cf_stage_history')) {
            \Schema::create('cf_stage_history', function ($t) {
                $t->increments('id');
                $t->unsignedInteger('file_id')->index();
                $t->unsignedInteger('stage_id');
                $t->unsignedInteger('user_id')->nullable();
                $t->dateTime('entered_at');
                $t->dateTime('left_at')->nullable();
                $t->unsignedInteger('owner_user_id')->nullable();
            });
        }
        // Agreed with Client Files but not (yet) in its migration: added to this
        // throwaway test database only, so both shapes can be tested.
        if (!\Schema::hasColumn('cf_stage_history', 'owner_user_id')) {
            \Schema::table('cf_stage_history', function ($t) {
                $t->unsignedInteger('owner_user_id')->nullable();
            });
        }
    }

    protected function requireTables()
    {
        if (!\Schema::hasTable('cf_files') || !\Schema::hasTable('cf_stages') || !\Schema::hasTable('cf_stage_history')) {
            $this->markTestSkipped('ClientFiles tables are not in the test database.');
        }
        \DB::table('cf_stage_history')->delete();
        \DB::table('cf_file_conversations')->delete();
        \DB::table('cf_files')->delete();
        \DB::table('cf_stages')->delete();
    }

    /** Intake, Prep, Review and a final Complete stage, in that order. */
    protected function stages(array $names = ['Intake' => 0, 'Prep' => 0, 'Review' => 0, 'Complete' => 1])
    {
        $this->requireTables();
        $this->st = [];
        foreach ($names as $name => $final) {
            $this->st[$name] = \DB::table('cf_stages')->insertGetId([
                'name' => $name, 'position' => count($this->st) + 1, 'is_final' => $final,
                'created_at' => self::NOW, 'updated_at' => self::NOW,
            ]);
        }
        return $this->st;
    }

    /** Options: owner (user), due (Y-m-d), closed_at, customer, label, changed_at. */
    protected function file($stage, array $o = [])
    {
        $customer = $o['customer'] ?? $this->makeCustomer();
        return \DB::table('cf_files')->insertGetId([
            'customer_id' => $customer->id,
            'label' => $o['label'] ?? '2026 return',
            'stage_id' => $this->st[$stage],
            'owner_user_id' => isset($o['owner']) ? $o['owner']->id : null,
            'closed_at' => $o['closed_at'] ?? null,
            'stage_changed_at' => $o['changed_at'] ?? '2026-06-10 12:00:00',
            'due_date' => $o['due'] ?? null,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ]);
    }

    /** One visit of a file to a stage. $owner: user or null. */
    protected function visit($fileId, $stage, $entered, $left = null, $owner = null)
    {
        return \DB::table('cf_stage_history')->insertGetId([
            'file_id' => $fileId,
            'stage_id' => $this->st[$stage],
            'entered_at' => $entered,
            'left_at' => $left,
            'owner_user_id' => $owner ? $owner->id : null,
        ]);
    }

    protected function link($fileId, $conversationId)
    {
        \DB::table('cf_file_conversations')->insert(['file_id' => $fileId, 'conversation_id' => $conversationId]);
    }

    /** The real column listing of a table, less some "table.column" entries. */
    protected function columnsWithout($table, array $drop)
    {
        return array_values(array_filter(\Schema::getColumnListing($table), function ($c) use ($table, $drop) {
            return !in_array($table . '.' . $c, $drop, true);
        }));
    }

    /** Runs $fn with the query log on and returns the SQL it sent. */
    protected function sql(callable $fn)
    {
        \DB::flushQueryLog();
        \DB::enableQueryLog();
        $fn();
        $sql = implode("\n", array_column(\DB::getQueryLog(), 'query'));
        \DB::disableQueryLog();
        return $sql;
    }

    protected function status(callable $fn)
    {
        try {
            $fn();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $e->getStatusCode();
        }
        return 200;
    }

    protected function csvLines($response)
    {
        return explode("\r\n", rtrim($this->csvBody($response), "\r\n"));
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Services\Bridge;
use Modules\FileAlerts\Services\Digest;
use Modules\FileAlerts\Services\PoolAlerts;
use Modules\FileAlerts\Tests\TestCase;

/**
 * Client files may be missing or older than the contract. Tables and columns
 * are marked missing through Bridge::$missing, because dropping a real one
 * would end the test transaction. Every query is logged to prove the missing
 * names are never sent to the database.
 */
class GuardsTest extends TestCase
{
    private $mb;
    private $ann;
    private $prep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->ann = $this->withEmails($this->agent([$this->mb], 'Ann'));
        $this->prep = $this->stage('Prep', 'pool');
    }

    private function sql(callable $fn)
    {
        \DB::flushQueryLog();
        \DB::enableQueryLog();
        $fn();
        $sql = implode("\n", array_column(\DB::getQueryLog(), 'query'));
        \DB::disableQueryLog();
        return $sql;
    }

    public function test_real_schema_is_ready()
    {
        $this->assertTrue(Bridge::ready());
        $this->assertTrue(Bridge::hasDueDates());
        $this->assertTrue(Bridge::hasHistory());
    }

    public function test_without_due_dates_nothing_is_late_but_stuck_still_works()
    {
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => '2026-12-01']);
        $stuck = $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'stage_days' => 9]);
        Bridge::$missing = ['cf_files.due_date'];
        $sql = $this->sql(function () {
            Digest::runScheduled();
        });
        $this->assertStringNotContainsString('`due_date`', $sql);
        $p = $this->emails(SendAlertEmail::DIGEST)[0]->payload;
        $this->assertSame([$stuck->id], array_column($p['items'], 'id'));
    }

    public function test_without_the_history_table_stage_changed_at_is_used()
    {
        $f = $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'stage_days' => 7]);
        \DB::table('cf_stage_history')->insert(['file_id' => $f->id, 'stage_id' => $this->prep->id, 'entered_at' => $this->local('2026-12-08 09:00'), 'left_at' => null]);
        Bridge::$missing = ['cf_stage_history'];
        $sql = $this->sql(function () {
            Digest::runScheduled();
        });
        $this->assertStringNotContainsString('cf_stage_history', $sql);
        $p = $this->emails(SendAlertEmail::DIGEST)[0]->payload;
        $this->assertSame(7, $p['items'][0]['stage_days']);
    }

    public function test_without_the_stage_list_table_everyone_who_can_open_it_is_alerted()
    {
        $bo = $this->agent([$this->mb], 'Bo');
        $listed = $this->stage('Listed', 'pool', ['users' => [$this->ann]]);
        $file = $this->file($listed, ['mailbox' => $this->mb]);
        Bridge::$missing = ['cf_stage_users'];
        $ids = PoolAlerts::fileEntered($file, $listed);
        sort($ids);
        $this->assertSame([$this->ann->id, $bo->id], $ids);
    }

    public function test_without_client_files_pool_alerts_do_nothing()
    {
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        Bridge::$missing = ['cf_files'];
        $sql = $this->sql(function () use ($file) {
            $this->assertSame([], PoolAlerts::fileEntered($file, $this->prep));
            \Eventy::action('clientfiles.stage_changed', $file, null, $this->prep, null);
        });
        $this->assertStringNotContainsString('cf_files', $sql);
        $this->assertSame([], $this->emails());
    }

    public function test_without_client_files_the_digest_records_why_and_sends_nothing()
    {
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => '2026-12-01']);
        Bridge::$missing = ['cf_stages'];
        $stats = Digest::runScheduled();
        $this->assertSame([], $this->emails());
        $this->assertSame(['no_client_files'], $stats['notes']);
        $this->assertSame(['Client files is not installed, so there was nothing to check.'], Digest::describe(Digest::lastRun('scheduled')->stats)['notes']);
    }

    public function test_missing_core_columns_count_as_not_installed()
    {
        Bridge::$missing = ['cf_files.owner_user_id'];
        $this->assertFalse(Bridge::ready());
        $this->assertSame([], Bridge::openFiles());
        $this->assertNull(Bridge::file(1));
        $this->assertSame([], Bridge::stageNames());
    }

    public function test_without_the_link_table_there_is_no_bell_and_no_crash()
    {
        $boss = $this->admin('Boss');
        $file = $this->file($this->prep, ['mailbox' => $this->mb]);
        Bridge::$missing = ['cf_file_conversations'];
        PoolAlerts::fileEntered($file, $this->prep);
        $this->assertSame([], $this->bellJobs());
        $this->assertSame([], Bridge::newestConversationIds([$file->id]));
    }

    public function test_mode_is_worked_out_without_client_files_own_method()
    {
        $row = (object) ['assign_mode' => 'pool', 'owner_user_id' => null];
        $this->assertSame('pool', Bridge::mode($row));
        $row->owner_user_id = 5;
        $this->assertSame('named', Bridge::mode($row));
        $row = (object) ['assign_mode' => 'named', 'owner_user_id' => null];
        $this->assertSame('pool', Bridge::mode($row));
        $this->assertNull(Bridge::mode(null));
    }

    public function test_settings_page_says_so_when_client_files_is_missing()
    {
        \Auth::login($this->admin());
        Bridge::$missing = ['cf_files'];
        $req = $this->bindRequest(\Illuminate\Http\Request::create('/file-alerts', 'GET'), 'filealerts.settings');
        $html = app(\Modules\FileAlerts\Http\Controllers\AlertsController::class)->index()->render();
        $this->assertStringContainsString('id="fa-no-cf"', $html);
        $this->assertMatchesRegularExpression('/id="fa-test"\s+disabled/', $html);

        Bridge::$missing = ['cf_files.due_date'];
        $html = app(\Modules\FileAlerts\Http\Controllers\AlertsController::class)->index()->render();
        $this->assertStringContainsString('id="fa-no-due"', $html);
    }
}

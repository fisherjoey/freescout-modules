<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Services\StageHistory;
use Modules\ClientFiles\Tests\TestCase;

/** cf_stage_history and the clientfiles.* hooks other modules rely on. */
class StageHistoryHooksTest extends TestCase
{
    private $mb;
    private $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->staff = $this->agent([$this->mb], 'Sue');
    }

    private function newFile($customer = null)
    {
        return ClientFile::fileFor($this->incoming($this->mb, $customer ?: $this->makeCustomer())->id);
    }

    private function move($file, $name, $user = null)
    {
        return FileService::moveStage($file->fresh(), $this->stage($name), $user ?: $this->staff)->fresh();
    }

    private function rows($file)
    {
        return StageHistory::rows($file)->map(function ($r) {
            return [(int) $r->stage_id, $r->left_at === null ? 'open' : 'closed', $r->user_id === null ? null : (int) $r->user_id];
        })->all();
    }

    // History

    public function test_a_file_opened_by_email_has_one_open_row_with_no_user()
    {
        $file = $this->newFile();

        $this->assertSame([[Stage::first_stage()->id, 'open', null]], $this->rows($file));
    }

    public function test_a_file_opened_by_hand_records_who_opened_it()
    {
        $conv = $this->incoming($this->mb, $this->makeCustomer());

        $file = FileService::openNew($conv, 'By hand', $this->staff);

        $this->assertSame([[Stage::first_stage()->id, 'open', $this->staff->id]], $this->rows($file));
    }

    public function test_each_move_closes_the_previous_row_and_opens_a_new_one()
    {
        $file = $this->newFile();
        $first = Stage::first_stage()->id;

        $this->move($file, 'Intake');
        $this->move($file, 'Prep');

        $this->assertSame([
            [$first, 'closed', null],
            [$this->stage('Intake')->id, 'closed', $this->staff->id],
            [$this->stage('Prep')->id, 'open', $this->staff->id],
        ], $this->rows($file));
        $rows = StageHistory::rows($file);
        $this->assertSame((string) $rows[0]->left_at, (string) $rows[1]->entered_at);
        $this->assertSame(1, \DB::table('cf_stage_history')->where('file_id', $file->id)->whereNull('left_at')->count());
    }

    public function test_going_back_to_an_earlier_stage_keeps_every_visit()
    {
        $file = $this->newFile();

        $this->move($file, 'Prep');
        $this->move($file, 'Review');
        $this->move($file, 'Prep');

        $prep = $this->stage('Prep')->id;
        $this->assertSame(2, \DB::table('cf_stage_history')->where('file_id', $file->id)->where('stage_id', $prep)->count());
        $this->assertCount(4, $this->rows($file));
        $this->assertSame([$prep, 'open', $this->staff->id], $this->rows($file)[3]);
    }

    public function test_completing_leaves_the_final_row_open_and_reopening_closes_it()
    {
        $file = $this->newFile();
        $final = Stage::where('is_final', 1)->first();

        $file = $this->move($file, $final->name);
        $this->assertSame([$final->id, 'open', $this->staff->id], $this->rows($file)[1]);
        $this->assertNotNull($file->closed_at);

        $file = $this->move($file, 'Filing');
        $this->assertSame([$final->id, 'closed', $this->staff->id], $this->rows($file)[1]);
        $this->assertSame([$this->stage('Filing')->id, 'open', $this->staff->id], $this->rows($file)[2]);
        $this->assertNull($file->closed_at);
    }

    public function test_moving_to_the_stage_it_is_in_adds_no_row()
    {
        $file = $this->newFile();
        $this->move($file, 'Prep');

        $this->move($file, 'Prep');

        $this->assertCount(2, $this->rows($file));
    }

    public function test_the_migration_backfills_one_row_per_file_and_runs_again_safely()
    {
        $a = $this->newFile();
        $b = $this->newFile();
        \DB::table('cf_stage_history')->whereIn('file_id', [$a->id, $b->id])->delete();
        \DB::table('cf_files')->where('id', $a->id)->update(['stage_changed_at' => '2026-11-02 09:30:00']);
        \DB::table('cf_files')->where('id', $b->id)->update(['stage_changed_at' => null, 'created_at' => '2026-10-01 08:00:00']);

        \ClientFilesDueDates::backfillHistory();
        \ClientFilesDueDates::backfillHistory();
        (new \ClientFilesDueDates())->up();

        $ra = \DB::table('cf_stage_history')->where('file_id', $a->id)->get();
        $rb = \DB::table('cf_stage_history')->where('file_id', $b->id)->get();
        $this->assertCount(1, $ra);
        $this->assertCount(1, $rb);
        $this->assertSame('2026-11-02 09:30:00', (string) $ra[0]->entered_at);
        $this->assertSame('2026-10-01 08:00:00', (string) $rb[0]->entered_at);
        $this->assertNull($ra[0]->left_at);
        $this->assertNull($ra[0]->user_id);
        $this->assertSame((int) $a->stage_id, (int) $ra[0]->stage_id);
    }

    public function test_the_schema_matches_the_contract()
    {
        foreach (['id', 'file_id', 'stage_id', 'user_id', 'entered_at', 'left_at'] as $col) {
            $this->assertTrue(\Schema::hasColumn('cf_stage_history', $col), $col);
        }
        $this->assertTrue(\Schema::hasColumn('cf_files', 'due_date'));
        $type = \DB::selectOne("select data_type from information_schema.columns where table_schema = database() and table_name = ? and column_name = 'due_date'", [\DB::getTablePrefix() . 'cf_files'])->data_type;
        $this->assertSame('date', strtolower($type));
        $indexed = collect(\DB::select('show index from ' . \DB::getTablePrefix() . 'cf_stage_history'))->pluck('Column_name')->unique()->values()->all();
        foreach (['file_id', 'stage_id', 'entered_at'] as $col) {
            $this->assertContains($col, $indexed);
        }
        $this->assertContains('due_date', collect(\DB::select('show index from ' . \DB::getTablePrefix() . 'cf_files'))->pluck('Column_name')->all());
    }

    // Hooks

    public function test_an_email_that_opens_a_file_fires_file_opened_once()
    {
        $hooks = $this->recordHooks();

        $file = $this->newFile();
        $this->incoming($this->mb, $file->customer, 'second email');

        $opened = $this->hooksNamed($hooks, 'clientfiles.file_opened');
        $this->assertCount(1, $opened);
        $this->assertSame($file->id, $opened[0][0]->id);
        $this->assertSame(Stage::first_stage()->id, $opened[0][1]->id);
        $this->assertCount(0, $this->hooksNamed($hooks, 'clientfiles.stage_changed'));
        $this->assertCount(0, $this->hooksNamed($hooks, 'clientfiles.owner_changed'));
    }

    public function test_a_file_opened_at_a_rotation_stage_also_fires_owner_changed()
    {
        $this->mode(Stage::first_stage()->name, Stage::MODE_ROUND_ROBIN, [$this->staff]);
        $hooks = $this->recordHooks();

        $file = $this->newFile();

        $this->assertSame(['clientfiles.file_opened', 'clientfiles.owner_changed'], array_column((array) $hooks->getArrayCopy(), 0));
        $owner = $this->hooksNamed($hooks, 'clientfiles.owner_changed')[0];
        $this->assertSame([$file->id, null, $this->staff->id, null], [$owner[0]->id, $owner[1], $owner[2], $owner[3]]);
        // The listener already sees the owner in the database.
        $this->assertSame($this->staff->id, (int) $owner[0]->owner_user_id);
    }

    public function test_opening_a_file_by_hand_fires_file_opened_with_its_stage()
    {
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        $hooks = $this->recordHooks();

        $file = FileService::openNew($conv, 'New', $this->staff);

        $opened = $this->hooksNamed($hooks, 'clientfiles.file_opened');
        $this->assertCount(1, $opened);
        $this->assertSame($file->id, $opened[0][0]->id);
    }

    public function test_stage_changed_carries_from_to_and_actor_after_the_change()
    {
        $file = $this->newFile();
        $seen = null;
        $hooks = $this->recordHooks();
        $probe = function ($f) use (&$seen) {
            $seen = (int) \DB::table('cf_files')->where('id', $f->id)->value('stage_id');
        };
        \Eventy::addAction('clientfiles.stage_changed', $probe, 10, 1);

        $this->move($file, 'Prep');
        \Eventy::removeAction('clientfiles.stage_changed', $probe, 10);

        $calls = $this->hooksNamed($hooks, 'clientfiles.stage_changed');
        $this->assertCount(1, $calls);
        $this->assertSame(Stage::first_stage()->id, $calls[0][1]->id);
        $this->assertSame($this->stage('Prep')->id, $calls[0][2]->id);
        $this->assertSame($this->staff->id, $calls[0][3]->id);
        $this->assertSame($this->stage('Prep')->id, $seen);
    }

    public function test_no_stage_changed_when_the_stage_is_the_same()
    {
        $file = $this->move($this->newFile(), 'Prep');
        $hooks = $this->recordHooks();

        $this->move($file, 'Prep');

        $this->assertCount(0, $hooks);
    }

    public function test_a_move_into_a_named_stage_fires_owner_changed_and_back_to_the_pool_too()
    {
        $abby = $this->agent([$this->mb], 'Abby');
        $this->mode('Intake', Stage::MODE_NAMED, [], $abby);
        $file = $this->newFile();
        $hooks = $this->recordHooks();

        $this->move($file, 'Intake');
        $this->move($file, 'Prep');

        $owners = $this->hooksNamed($hooks, 'clientfiles.owner_changed');
        $this->assertCount(2, $owners);
        $this->assertSame([null, $abby->id], [$owners[0][1], $owners[0][2]]);
        $this->assertSame([$abby->id, null], [$owners[1][1], $owners[1][2]]);
        $this->assertSame($this->staff->id, $owners[1][3]->id);
        // stage_changed comes first for each move.
        $this->assertSame(['clientfiles.stage_changed', 'clientfiles.owner_changed', 'clientfiles.stage_changed', 'clientfiles.owner_changed'], array_column($hooks->getArrayCopy(), 0));
    }

    public function test_take_and_release_fire_owner_changed_once_each_and_not_when_nothing_changes()
    {
        $file = $this->newFile();
        $hooks = $this->recordHooks();

        FileService::take($file, $this->staff);
        FileService::take($file->fresh(), $this->staff);
        FileService::release($file->fresh(), $this->staff);
        FileService::release($file->fresh(), $this->staff);

        $owners = $this->hooksNamed($hooks, 'clientfiles.owner_changed');
        $this->assertCount(2, $owners);
        $this->assertSame([null, $this->staff->id], [$owners[0][1], $owners[0][2]]);
        $this->assertSame([$this->staff->id, null], [$owners[1][1], $owners[1][2]]);
    }

    public function test_due_state_and_ordered_stages_are_public_helpers()
    {
        $file = $this->newFile();
        $this->assertContains(FileService::dueState($file), ['none', 'ok', 'soon', 'late']);
        $this->assertSame(Stage::orderBy('position')->orderBy('id')->pluck('id')->all(), Stage::ordered()->pluck('id')->all());
        $this->assertTrue(FileService::canAccess($file, $this->staff));
        $this->assertFalse(FileService::canAccess($file, $this->agent([$this->makeMailbox()])));
    }
}

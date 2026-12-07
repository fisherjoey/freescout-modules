<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Services\Assigner;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Tests\TestCase;

class AssignmentModesTest extends TestCase
{
    private $mb;
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->admin = $this->makeUser(true, 'Boss');
    }

    /** A new file (pool first stage) for a new customer in $mb. */
    private function file($mb = null)
    {
        $c = $this->incoming($mb ?: $this->mb, $this->makeCustomer());
        return ClientFile::fileFor($c->id);
    }

    private function toStage($file, $name)
    {
        return FileService::moveStage($file->fresh(), $this->stage($name), $this->admin)->fresh();
    }

    private function disable($user)
    {
        $user->status = \App\User::STATUS_DISABLED;
        $user->save();
    }

    // Round robin

    public function test_round_robin_hands_files_out_in_turn_and_wraps()
    {
        $a = $this->agent([$this->mb], 'Ann');
        $b = $this->agent([$this->mb], 'Bo');
        $c = $this->agent([$this->mb], 'Cy');
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$a, $b, $c]);

        $owners = [];
        for ($i = 0; $i < 4; $i++) {
            $owners[] = $this->toStage($this->file(), 'Prep')->owner_user_id;
        }

        $this->assertSame([$a->id, $b->id, $c->id, $a->id], $owners);
    }

    public function test_round_robin_cursor_is_kept_in_the_database()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$a, $b]);

        $this->toStage($this->file(), 'Prep');

        $this->assertSame($a->id, (int) \DB::table('cf_stages')->where('name', 'Prep')->value('rr_last_user_id'));
        // A fresh request (new model instances) continues from the stored cursor.
        $this->assertSame($b->id, $this->toStage($this->file(), 'Prep')->owner_user_id);
    }

    public function test_round_robin_cursor_is_per_stage()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$a, $b]);
        $this->mode('Review', Stage::MODE_ROUND_ROBIN, [$a, $b]);

        $this->toStage($this->file(), 'Prep');                 // a
        $this->toStage($this->file(), 'Prep');                 // b
        $first_review = $this->toStage($this->file(), 'Review');

        $this->assertSame($a->id, $first_review->owner_user_id);
    }

    public function test_round_robin_skips_disabled_users()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $c = $this->agent([$this->mb]);
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$a, $b, $c]);
        $this->disable($b);

        $owners = [];
        for ($i = 0; $i < 3; $i++) {
            $owners[] = $this->toStage($this->file(), 'Prep')->owner_user_id;
        }

        $this->assertSame([$a->id, $c->id, $a->id], $owners);
    }

    public function test_round_robin_skips_users_without_mailbox_access()
    {
        $a = $this->agent([$this->mb]);
        $outsider = $this->agent([$this->makeMailbox()]);
        $c = $this->agent([$this->mb]);
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$a, $outsider, $c]);

        $owners = [];
        for ($i = 0; $i < 3; $i++) {
            $owners[] = $this->toStage($this->file(), 'Prep')->owner_user_id;
        }

        $this->assertSame([$a->id, $c->id, $a->id], $owners);
    }

    public function test_round_robin_continues_after_the_cursor_user_leaves_the_list()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $c = $this->agent([$this->mb]);
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$a, $b, $c]);
        $this->toStage($this->file(), 'Prep'); // a
        $this->toStage($this->file(), 'Prep'); // b, cursor = b

        $this->stage('Prep')->setUserIds([$a->id, $c->id]);

        $this->assertSame($c->id, $this->toStage($this->file(), 'Prep')->owner_user_id);
    }

    // Least loaded

    public function test_least_loaded_picks_the_person_with_fewest_open_files()
    {
        $a = $this->agent([$this->mb], 'Ann');
        $b = $this->agent([$this->mb], 'Bo');
        FileService::take($this->file(), $a);
        FileService::take($this->file(), $a);
        // b was handed a file more recently than a (then finished it), so only
        // the load can make b the pick.
        $done = $this->file();
        FileService::take($done, $b);
        $this->toStage($done, 'Complete');
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$a, $b]);

        $this->assertSame($b->id, $this->toStage($this->file(), 'Review')->owner_user_id);
    }

    public function test_least_loaded_counts_only_open_files()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        FileService::take($this->file(), $b);
        $done = $this->file();
        FileService::take($done, $a);           // a assigned after b
        // A final stage with a named owner leaves the closed file owned by a.
        $this->mode('Complete', Stage::MODE_NAMED, [], $a);
        $this->toStage($done, 'Complete');
        $this->assertSame($a->id, $done->fresh()->owner_user_id);
        $this->assertNotNull($done->fresh()->closed_at);
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$a, $b]);

        $this->assertSame($a->id, $this->toStage($this->file(), 'Review')->owner_user_id);
    }

    public function test_least_loaded_tie_goes_to_who_was_assigned_longest_ago()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        // Both end up with one open file; b got theirs first.
        FileService::take($this->file(), $b);
        FileService::take($this->file(), $a);
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$a, $b]);

        $this->assertSame($b->id, $this->toStage($this->file(), 'Review')->owner_user_id);
    }

    public function test_least_loaded_full_tie_goes_to_the_lowest_id()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$b, $a]);

        $this->assertSame($a->id, $this->toStage($this->file(), 'Review')->owner_user_id);
    }

    public function test_least_loaded_does_not_count_the_file_being_moved()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        FileService::take($this->file(), $b);    // b: 1 other file, assigned first
        $moving = $this->file();
        FileService::take($moving, $a);           // a owns only the file being moved
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$a, $b]);

        $this->assertSame($a->id, $this->toStage($moving, 'Review')->owner_user_id);
    }

    public function test_least_loaded_skips_disabled_and_outsiders_even_when_idle()
    {
        $busy = $this->agent([$this->mb]);
        $idle_disabled = $this->agent([$this->mb]);
        $idle_outsider = $this->agent([$this->makeMailbox()]);
        FileService::take($this->file(), $busy);
        FileService::take($this->file(), $busy);
        $this->disable($idle_disabled);
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$busy, $idle_disabled, $idle_outsider]);

        $this->assertSame($busy->id, $this->toStage($this->file(), 'Review')->owner_user_id);
    }

    public function test_least_loaded_spreads_a_batch_evenly()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $c = $this->agent([$this->mb]);
        FileService::take($this->file(), $c);     // c starts one ahead
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$a, $b, $c]);

        for ($i = 0; $i < 5; $i++) {
            $this->toStage($this->file(), 'Review');
        }

        $loads = Assigner::loads([$a->id, $b->id, $c->id]);
        $this->assertSame([2, 2, 2], [(int) $loads[$a->id], (int) $loads[$b->id], (int) $loads[$c->id]]);
    }

    public function test_taking_a_file_counts_as_being_assigned_for_tie_breaks()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$a, $b]);
        // a took a file and finished it: load 0 again, but recently assigned.
        $f = $this->file();
        FileService::take($f, $a);
        $this->toStage($f, 'Complete');

        $this->assertSame($b->id, $this->toStage($this->file(), 'Review')->owner_user_id);
    }

    // Eligibility and fallback

    public function test_admins_can_see_every_mailbox_so_they_are_eligible()
    {
        $boss = $this->makeUser(true, 'Admin');
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$boss]);

        $this->assertSame($boss->id, $this->toStage($this->file(), 'Prep')->owner_user_id);
    }

    public function test_eligible_users_need_access_to_every_mailbox_in_the_file()
    {
        $other = $this->makeMailbox();
        $one_box = $this->agent([$this->mb]);
        $both = $this->agent([$this->mb, $other]);
        $cust = $this->makeCustomer();
        $first = $this->incoming($this->mb, $cust);
        $file = ClientFile::fileFor($first->id);
        // New email to another mailbox opens its own file (0.2.1), so link it by hand.
        FileService::link($file, $this->incoming($other, $cust, 'from the other box'));
        $this->assertCount(2, $file->conversationIds());
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$one_box, $both]);

        $this->assertSame($both->id, $this->toStage($file, 'Prep')->owner_user_id);
    }

    public function test_nobody_eligible_falls_back_to_the_pool_and_logs_it()
    {
        $outsider = $this->agent([$this->makeMailbox()]);
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$outsider]);
        $f = $this->file();
        FileService::take($f, $this->admin);

        $moved = $this->toStage($f, 'Prep');

        $this->assertNull($moved->owner_user_id);
        $this->assertNull(\App\Conversation::find($f->conversationIds()->first())->user_id);
        $this->assertContains('Nobody eligible for round robin in "Prep"; left in the pool', $this->eventTexts($f));
    }

    public function test_empty_list_falls_back_to_the_pool()
    {
        $this->mode('Review', Stage::MODE_LEAST_LOADED, []);

        $moved = $this->toStage($this->file(), 'Review');

        $this->assertNull($moved->owner_user_id);
        $this->assertStringContainsString('Nobody eligible for least loaded', implode('|', $this->eventTexts($moved)));
    }

    public function test_rotation_assigns_every_conversation_and_logs_the_pick()
    {
        $a = $this->agent([$this->mb], 'Ann');
        $cust = $this->makeCustomer();
        $one = $this->incoming($this->mb, $cust);
        $two = $this->incoming($this->mb, $cust, 'second');
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$a]);

        $f = $this->toStage(ClientFile::fileFor($one->id), 'Prep');

        $this->assertSame($a->id, $one->fresh()->user_id);
        $this->assertSame($a->id, $two->fresh()->user_id);
        $this->assertContains('Assigned to Ann Test (round robin)', $this->eventTexts($f));
    }

    // Where modes apply

    public function test_a_new_file_at_a_rotation_first_stage_is_assigned()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $this->mode('Engagement requested', Stage::MODE_ROUND_ROBIN, [$a, $b]);

        $c1 = $this->incoming($this->mb, $this->makeCustomer());
        $c2 = $this->incoming($this->mb, $this->makeCustomer());

        $this->assertSame($a->id, ClientFile::fileFor($c1->id)->owner_user_id);
        $this->assertSame($a->id, $c1->user_id);
        $this->assertSame($b->id, $c2->user_id);
    }

    public function test_a_second_email_into_an_open_file_does_not_rotate_again()
    {
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $this->mode('Engagement requested', Stage::MODE_ROUND_ROBIN, [$a, $b]);
        $cust = $this->makeCustomer();

        $this->incoming($this->mb, $cust);
        $again = $this->incoming($this->mb, $cust, 'again');

        $this->assertSame($a->id, $again->user_id);
        $this->assertSame($a->id, (int) $this->stage('Engagement requested')->rr_last_user_id);
    }

    public function test_opening_a_new_file_by_hand_uses_the_first_stage_mode()
    {
        $a = $this->agent([$this->mb]);
        $this->mode('Engagement requested', Stage::MODE_LEAST_LOADED, [$a]);
        $conv = $this->incoming($this->mb, $this->makeCustomer());

        $new = FileService::openNew($conv, '2026 T2', $this->admin);

        $this->assertSame($a->id, $new->owner_user_id);
        $this->assertSame($a->id, $conv->fresh()->user_id);
    }

    public function test_named_mode_still_ignores_mailbox_access()
    {
        $abby = $this->makeUser(false, 'Abby');   // no mailbox access at all
        $this->mode('Intake', Stage::MODE_NAMED, [], $abby);

        $this->assertSame($abby->id, $this->toStage($this->file(), 'Intake')->owner_user_id);
    }

    public function test_legacy_rows_with_only_an_owner_behave_as_named()
    {
        $abby = $this->makeUser(false, 'Abby');
        \DB::table('cf_stages')->where('name', 'Intake')->update(['owner_user_id' => $abby->id, 'assign_mode' => 'pool']);

        $this->assertSame(Stage::MODE_NAMED, $this->stage('Intake')->mode());
        $this->assertSame($abby->id, $this->toStage($this->file(), 'Intake')->owner_user_id);
    }

    // Migration

    public function test_migration_maps_owner_rows_to_named_and_the_rest_to_pool()
    {
        $abby = $this->makeUser(false, 'Abby');
        \DB::table('cf_stages')->update(['assign_mode' => 'round_robin']);
        \DB::table('cf_stages')->where('name', 'Intake')->update(['owner_user_id' => $abby->id]);

        \ClientFilesAssignmentModes::mapExistingStages();

        $modes = \DB::table('cf_stages')->pluck('assign_mode', 'name');
        $this->assertSame('named', $modes['Intake']);
        $this->assertSame('pool', $modes['Prep']);
        $this->assertSame('pool', $modes['Engagement requested']);
    }

    public function test_migration_up_is_idempotent_on_an_already_migrated_database()
    {
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$this->admin]);

        (new \ClientFilesAssignmentModes())->up();

        $this->assertSame(1, \DB::table('cf_counters')->where('name', 'assign')->count());
        // Not remapped: the explicit mode survives.
        $this->assertSame('round_robin', $this->stage('Prep')->assign_mode);
    }

    // Locking

    private function probeLock()
    {
        $default = config('database.default');
        config(['database.connections.cf_probe' => config("database.connections.$default")]);
        try {
            \DB::connection('cf_probe')->select("select value from cf_counters where name = 'assign' for update nowait");
            return false;
        } catch (\Illuminate\Database\QueryException $e) {
            return true;
        } finally {
            \DB::purge('cf_probe');
        }
    }

    public function test_the_counter_row_is_free_before_any_pick()
    {
        // Control for the next test: the probe connection can lock the row.
        $this->assertFalse($this->probeLock());
    }

    public function test_the_counter_row_is_locked_while_a_rotation_pick_runs()
    {
        $a = $this->agent([$this->mb]);
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$a]);
        $file = $this->file();
        $seen = null;
        Assigner::$afterLock = function () use (&$seen) {
            $seen = $this->probeLock();
        };

        $this->toStage($file, 'Review');

        $this->assertTrue($seen, 'Another connection could lock the counter row during the pick');
    }

    public function test_the_lock_is_taken_before_loads_are_read()
    {
        $a = $this->agent([$this->mb]);
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$a]);
        $file = $this->file();
        \DB::enableQueryLog();
        \DB::flushQueryLog();

        $this->toStage($file, 'Review');

        $sql = array_column(\DB::getQueryLog(), 'query');
        \DB::disableQueryLog();
        $lock = $load = null;
        foreach ($sql as $i => $q) {
            if ($lock === null && stripos($q, 'cf_counters') !== false && stripos($q, 'for update') !== false) {
                $lock = $i;
            }
            if ($load === null && stripos($q, 'count(*) as n') !== false && stripos($q, 'cf_files') !== false) {
                $load = $i;
            }
        }
        $this->assertNotNull($lock);
        $this->assertNotNull($load);
        $this->assertLessThan($load, $lock);
    }

    public function test_a_pick_made_while_another_waits_sees_the_first_owner()
    {
        // Simulates the second of two concurrent requests: it only gets the lock
        // after the first stored its owner, so it must not pick the same person.
        $a = $this->agent([$this->mb]);
        $b = $this->agent([$this->mb]);
        $this->mode('Review', Stage::MODE_LEAST_LOADED, [$a, $b]);
        $first = $this->file();
        $second = $this->file();

        $o1 = $this->toStage($first, 'Review')->owner_user_id;
        $o2 = $this->toStage($second, 'Review')->owner_user_id;

        $this->assertNotSame($o1, $o2);
    }
}

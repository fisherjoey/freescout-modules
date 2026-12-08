<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Services\Assigner;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Services\Households;
use Modules\ClientFiles\Tests\TestCase;

/** "Same preparer as last year". */
class PreferredPreparerTest extends TestCase
{
    private $mb;
    private $admin;
    private $pat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->admin = $this->makeUser(true, 'Boss');
        $this->pat = $this->agent([$this->mb], 'Pat');
        $this->prefer('Prep');
    }

    private function prefer($name, $on = true)
    {
        \DB::table('cf_stages')->where('name', $name)->update(['prefer_previous_owner' => $on ? 1 : 0]);
    }

    private function fileOf($customer, $mb = null)
    {
        return ClientFile::fileFor($this->incoming($mb ?: $this->mb, $customer)->id);
    }

    private function move($file, $name)
    {
        return FileService::moveStage($file->fresh(), $this->stage($name), $this->admin)->fresh();
    }

    /** A file of $customer that $owner handled at $stage, then completed. */
    private function lastYear($customer, $owner, $stage = 'Prep')
    {
        $file = $this->fileOf($customer);
        $file = $this->move($file, $stage);
        FileService::take($file, $owner);
        $this->move($file, 'Complete');
        return $file->fresh();
    }

    private function ctl()
    {
        return $this->app->make(ClientFilesController::class);
    }

    public function test_the_owner_is_stored_on_the_row_when_the_file_leaves_the_stage()
    {
        $cust = $this->makeCustomer();
        $file = $this->lastYear($cust, $this->pat);

        $prep = \DB::table('cf_stage_history')->where('file_id', $file->id)->where('stage_id', $this->stage('Prep')->id)->first();
        $final = \DB::table('cf_stage_history')->where('file_id', $file->id)->whereNull('left_at')->first();
        $this->assertSame($this->pat->id, (int) $prep->owner_user_id);
        $this->assertNull($final->owner_user_id);
        $this->assertSame((int) $this->stage('Complete')->id, (int) $final->stage_id);
    }

    public function test_a_pool_stage_gives_a_returning_client_to_last_years_preparer()
    {
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat);
        $new = $this->fileOf($cust, null);
        $conv = \App\Conversation::find($new->conversationIds()->first());
        $hooks = $this->recordHooks();

        $new = $this->move($new, 'Prep');

        $this->assertSame($this->pat->id, $new->owner_user_id);
        $this->assertSame($this->pat->id, (int) $conv->fresh()->user_id);
        $this->assertContains("Assigned to Pat Test (last year's preparer: they had this client's previous file at this stage)", $this->eventTexts($new));
        $owners = $this->hooksNamed($hooks, 'clientfiles.owner_changed');
        $this->assertCount(1, $owners);
        $this->assertSame([null, $this->pat->id, $this->admin->id], [$owners[0][1], $owners[0][2], $owners[0][3]->id]);
    }

    public function test_with_the_setting_off_the_pool_stays_a_pool()
    {
        $this->prefer('Prep', false);
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat);

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertNull($new->owner_user_id);
    }

    public function test_without_a_previous_file_the_stage_mode_runs_quietly()
    {
        $new = $this->move($this->fileOf($this->makeCustomer()), 'Prep');

        $this->assertNull($new->owner_user_id);
        $this->assertEmpty(array_filter($this->eventTexts($new), function ($t) {
            return stripos($t, "last year") !== false;
        }));
    }

    public function test_a_household_members_previous_file_counts()
    {
        $wife = $this->makeCustomer();
        $husband = $this->makeCustomer();
        Households::create('Kim family', $wife, null);
        Households::addMember(Households::ofCustomer($wife->id), $husband, null);
        $this->lastYear($wife, $this->pat);

        $new = $this->move($this->fileOf($husband), 'Prep');

        $this->assertSame($this->pat->id, $new->owner_user_id);
    }

    public function test_another_clients_file_does_not_count()
    {
        $this->lastYear($this->makeCustomer(), $this->pat);

        $new = $this->move($this->fileOf($this->makeCustomer()), 'Prep');

        $this->assertNull($new->owner_user_id);
    }

    public function test_the_most_recent_completed_file_wins()
    {
        $cust = $this->makeCustomer();
        $ann = $this->agent([$this->mb], 'Ann');
        $older = $this->lastYear($cust, $ann);
        $newer = $this->lastYear($cust, $this->pat);
        \DB::table('cf_files')->where('id', $older->id)->update(['closed_at' => now()->subYears(2)]);
        \DB::table('cf_files')->where('id', $newer->id)->update(['closed_at' => now()->subYear()]);

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertSame($this->pat->id, $new->owner_user_id);
    }

    public function test_an_open_earlier_file_does_not_count()
    {
        $cust = $this->makeCustomer();
        $open = $this->move($this->fileOf($cust), 'Prep');
        FileService::take($open, $this->pat);
        $this->move($open, 'Review');
        // A second file for the same client in the same mailbox, opened by hand.
        $conv = $this->incoming($this->mb, $cust);
        $second = FileService::openNew($conv, 'Other', $this->admin);

        $second = $this->move($second, 'Prep');

        $this->assertNull($second->owner_user_id);
        $this->assertNull(Assigner::previousOwnerId($second, $this->stage('Prep')));
    }

    public function test_only_the_same_stage_counts()
    {
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat, 'Review');

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertNull($new->owner_user_id);
    }

    public function test_the_last_visit_to_the_stage_wins()
    {
        $cust = $this->makeCustomer();
        $ann = $this->agent([$this->mb], 'Ann');
        $old = $this->move($this->fileOf($cust), 'Prep');
        FileService::take($old, $ann);
        $old = $this->move($old, 'Review');
        $old = $this->move($old, 'Prep');
        FileService::take($old->fresh(), $this->pat);
        $this->move($old, 'Complete');

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertSame($this->pat->id, $new->owner_user_id);
    }

    public function test_a_disabled_preparer_is_skipped_and_named_in_the_history()
    {
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat);
        $this->pat->status = \App\User::STATUS_DISABLED;
        $this->pat->save();

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertNull($new->owner_user_id);
        $this->assertContains("Last year's preparer is not available (their account is not active), handed to the pool", $this->eventTexts($new));
    }

    public function test_the_fallback_line_never_names_the_earlier_preparer_or_client()
    {
        // The earlier file is a household member's, in a mailbox the reader may not open.
        $other = $this->makeMailbox();
        $other->users()->attach($this->pat->id);
        $wife = $this->makeCustomer();
        $husband = $this->makeCustomer();
        Households::create('Kim family', $wife, null);
        Households::addMember(Households::ofCustomer($wife->id), $husband, null);
        $old = FileService::moveStage(ClientFile::fileFor($this->incoming($other, $wife)->id), $this->stage('Prep'), $this->admin);
        FileService::take($old->fresh(), $this->pat);
        $this->move($old, 'Complete');
        $this->mb->users()->detach($this->pat->id);

        $new = $this->move($this->fileOf($husband), 'Prep');

        $this->assertNull($new->owner_user_id);
        $texts = implode("\n", $this->eventTexts($new));
        $this->assertStringContainsString("Last year's preparer is not available (they cannot open every conversation in this file), handed to the pool", $texts);
        $this->assertStringNotContainsString('Pat', $texts);
        $this->assertStringNotContainsString($wife->first_name, $texts);
    }

    public function test_a_preparer_who_cannot_open_the_new_conversations_is_skipped()
    {
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat);
        $this->mb->users()->detach($this->pat->id);
        $new = $this->fileOf($cust);
        $conv = \App\Conversation::find($new->conversationIds()->first());

        $new = $this->move($new, 'Prep');

        $this->assertNull($new->owner_user_id);
        $this->assertNull($conv->fresh()->user_id);
        $this->assertContains("Last year's preparer is not available (they cannot open every conversation in this file), handed to the pool", $this->eventTexts($new));
    }

    public function test_a_restricted_preparer_never_gets_an_unseen_conversation()
    {
        $cust = $this->makeCustomer();
        $rita = $this->restricted([$this->mb], 'Rita');
        $old = $this->move($this->fileOf($cust), 'Prep');
        // She could work last year's file because its conversation was assigned to her.
        foreach ($old->conversationIds() as $cid) {
            \DB::table('conversations')->where('id', $cid)->update(['user_id' => $rita->id]);
        }
        FileService::take($old->fresh(), $rita);
        $this->move($old, 'Complete');

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertNull($new->owner_user_id);
        foreach ($new->conversationIds() as $cid) {
            $this->assertNotSame($rita->id, (int) \App\Conversation::find($cid)->user_id);
        }
    }

    public function test_a_rotation_stage_prefers_last_years_person_in_its_list()
    {
        $ann = $this->agent([$this->mb], 'Ann');
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$ann, $this->pat]);
        $this->prefer('Prep');
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat);
        \DB::table('cf_stages')->where('name', 'Prep')->update(['rr_last_user_id' => null]);

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertSame($this->pat->id, $new->owner_user_id);
    }

    public function test_a_rotation_stage_falls_back_when_the_person_left_its_list()
    {
        $ann = $this->agent([$this->mb], 'Ann');
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat);
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$ann]);
        $this->prefer('Prep');

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertSame($ann->id, $new->owner_user_id);
        $this->assertContains("Last year's preparer is not available (they are not in this stage's list), assigned by round robin instead", $this->eventTexts($new));
    }

    public function test_a_named_stage_falls_back_to_its_person()
    {
        $nina = $this->agent([$this->mb], 'Nina');
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat);
        $this->mode('Prep', Stage::MODE_NAMED, [], $nina);
        $this->prefer('Prep');
        $this->pat->status = \App\User::STATUS_DISABLED;
        $this->pat->save();

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertSame($nina->id, $new->owner_user_id);
        $this->assertContains("Last year's preparer is not available (their account is not active), given to the named person instead", $this->eventTexts($new));
    }

    public function test_a_previous_file_nobody_owned_at_the_stage_gives_no_preference()
    {
        $cust = $this->makeCustomer();
        $old = $this->move($this->fileOf($cust), 'Prep');
        $this->move($old, 'Complete');

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertNull($new->owner_user_id);
        $this->assertNull(Assigner::previousOwnerId($new, $this->stage('Prep')));
    }

    public function test_a_least_loaded_stage_falls_back_and_says_so()
    {
        $ann = $this->agent([$this->mb], 'Ann');
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat);
        $this->mode('Prep', Stage::MODE_LEAST_LOADED, [$ann]);
        $this->prefer('Prep');

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertSame($ann->id, $new->owner_user_id);
        $this->assertContains("Last year's preparer is not available (they are not in this stage's list), assigned to the least loaded person instead", $this->eventTexts($new));
    }

    public function test_a_deleted_previous_preparer_is_skipped()
    {
        $cust = $this->makeCustomer();
        $old = $this->lastYear($cust, $this->pat);
        \DB::table('cf_stage_history')->where('file_id', $old->id)->whereNotNull('owner_user_id')->update(['owner_user_id' => 999999]);

        $new = $this->move($this->fileOf($cust), 'Prep');

        $this->assertNull($new->owner_user_id);
        $this->assertContains("Last year's preparer is not available (their account is not active), handed to the pool", $this->eventTexts($new));
    }

    public function test_a_new_file_opening_at_a_preferring_first_stage_goes_to_last_years_person()
    {
        $first = Stage::first_stage();
        $cust = $this->makeCustomer();
        $old = $this->fileOf($cust);
        FileService::take($old, $this->pat);
        $this->move($old, 'Complete');
        $this->prefer($first->name);
        $hooks = $this->recordHooks();

        $new = $this->fileOf($cust);

        $this->assertNotSame($old->id, $new->id);
        $this->assertSame($this->pat->id, $new->owner_user_id);
        $this->assertSame($this->pat->id, (int) \App\Conversation::find($new->conversationIds()->first())->user_id);
        $this->assertCount(1, $this->hooksNamed($hooks, 'clientfiles.owner_changed'));
    }

    public function test_the_preferred_pick_holds_the_assignment_lock_and_counts_as_an_assignment()
    {
        $cust = $this->makeCustomer();
        $this->lastYear($cust, $this->pat);
        $new = $this->fileOf($cust);
        $locked = null;
        Assigner::$afterLock = function () use (&$locked) {
            $locked = true;
        };
        $before = (int) \DB::table('cf_counters')->where('name', 'assign')->value('value');
        \DB::enableQueryLog();
        \DB::flushQueryLog();

        $this->move($new, 'Prep');

        $sql = array_column(\DB::getQueryLog(), 'query');
        \DB::disableQueryLog();
        $lock = $store = null;
        foreach ($sql as $i => $q) {
            if ($lock === null && stripos($q, 'cf_counters') !== false && stripos($q, 'for update') !== false) {
                $lock = $i;
            }
            if ($store === null && stripos($q, 'update') === 0 && stripos($q, 'cf_files') !== false && stripos($q, 'owner_user_id') !== false) {
                $store = $i;
            }
        }
        $this->assertTrue($locked);
        $this->assertNotNull($lock, 'The preferred pick did not lock the counter row');
        $this->assertNotNull($store);
        $this->assertLessThan($store, $lock);
        $this->assertSame($before + 1, (int) \DB::table('cf_counters')->where('name', 'assign')->value('value'));
        $this->assertSame($before + 1, (int) \DB::table('cf_assignees')->where('user_id', $this->pat->id)->value('last_seq'));
    }

    // Stage editor and board

    private function rows(array $changes = [])
    {
        $rows = [];
        foreach (Stage::ordered() as $i => $s) {
            $rows[$i] = ['id' => $s->id, 'name' => $s->name, 'assign_mode' => $s->mode(),
                'owner_user_id' => $s->owner_user_id, 'is_final' => $s->is_final, 'users' => ['']];
            if (isset($changes[$s->name])) {
                $rows[$i] = array_merge($rows[$i], $changes[$s->name]);
            }
        }
        return $rows;
    }

    public function test_the_stage_editor_saves_the_setting_and_unticking_turns_it_off()
    {
        \Auth::login($this->admin);
        $this->prefer('Prep', false);

        $this->ctl()->saveStages(Request::create('/', 'POST', ['stages' => $this->rows(['Review' => ['prefer_previous_owner' => '1']])]));

        $this->assertSame(1, (int) $this->stage('Review')->prefer_previous_owner);
        $this->assertSame(0, (int) $this->stage('Prep')->prefer_previous_owner);

        $this->ctl()->saveStages(Request::create('/', 'POST', ['stages' => $this->rows()]));
        $this->assertSame(0, (int) $this->stage('Review')->prefer_previous_owner);
    }

    public function test_an_array_for_the_setting_is_a_422()
    {
        \Auth::login($this->admin);
        try {
            $this->ctl()->saveStages(Request::create('/', 'POST', ['stages' => $this->rows(['Review' => ['prefer_previous_owner' => ['1']]])]));
            $this->fail('Expected 422');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame(0, (int) $this->stage('Review')->prefer_previous_owner);
    }

    public function test_the_stage_editor_explains_the_setting_in_one_sentence()
    {
        \Auth::login($this->admin);
        $this->bindRequest(Request::create('/client-files/stages', 'GET'), 'clientfiles.stages');

        $html = $this->ctl()->stages()->render();

        $prep = Stage::ordered()->search(function ($s) {
            return $s->name === 'Prep';
        });
        $this->assertMatchesRegularExpression('/name="stages\[' . $prep . '\]\[prefer_previous_owner\]" value="1" aria-describedby="[^"]+"\s+checked/', $html);
        $this->assertStringContainsString('Gives the file to whoever had this client&#039;s previous file at this stage, if they can still take it.', $html);
    }

    public function test_the_board_header_says_the_stage_prefers_last_years_preparer()
    {
        \Auth::login($this->admin);
        $req = $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');

        $html = $this->ctl()->board($req)->render();

        $this->assertSame(1, substr_count($html, 'cf-prefer-label'));
        $this->assertStringContainsString('Last year&#039;s preparer first', $html);
    }

    public function test_the_migration_can_run_again()
    {
        (new \ClientFilesPreferredPreparer())->up();

        $this->assertTrue(\Schema::hasColumn('cf_stages', 'prefer_previous_owner'));
        $this->assertTrue(\Schema::hasColumn('cf_stage_history', 'owner_user_id'));
        $this->assertSame(1, (int) $this->stage('Prep')->prefer_previous_owner);
    }
}

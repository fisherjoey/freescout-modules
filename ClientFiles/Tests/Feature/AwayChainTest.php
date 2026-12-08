<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Carbon\Carbon;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Services\Assigner;
use Modules\ClientFiles\Services\Away;
use Modules\ClientFiles\Services\DueDates;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Tests\TestCase;

/**
 * Away periods that follow or overlap each other, "see only assigned"
 * owners coming back, and the locking around hand-overs (review 4).
 */
class AwayChainTest extends TestCase
{
    private $mb;
    private $ann;
    private $ben;
    private $cat;

    protected function setUp(): void
    {
        parent::setUp();
        DueDates::$now = Carbon::create(2027, 3, 1, 9, 0, 0);
        $this->mb = $this->makeMailbox();
        $this->ann = $this->agent([$this->mb], 'Ann');
        $this->ben = $this->agent([$this->mb], 'Ben');
        $this->cat = $this->agent([$this->mb], 'Cat');
    }

    private function fileOf($owner)
    {
        $file = ClientFile::fileFor($this->incoming($this->mb, $this->makeCustomer())->id);
        FileService::take($file, $owner);
        return $file->fresh();
    }

    private function runOn($y, $m, $d)
    {
        DueDates::$now = Carbon::create($y, $m, $d, 0, 15, 0);
        return Away::sync();
    }

    private function owner($file)
    {
        return (int) $file->fresh()->owner_user_id;
    }

    /** An away record written directly, as an older version or a race could leave it. */
    private function rawRecord($user, $from, $to, $delegate)
    {
        return \DB::table('cf_away')->insertGetId([
            'user_id' => $user->id, 'delegate_user_id' => $delegate->id, 'starts_on' => $from, 'ends_on' => $to,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // M1: back-to-back periods

    public function test_back_to_back_periods_return_the_file_to_its_owner_when_the_later_record_is_older()
    {
        $file = $this->fileOf($this->ann);
        Away::set($this->ben, '2027-03-11', '2027-03-20', $this->cat, $this->ben); // lower id
        Away::set($this->ann, '2027-03-01', '2027-03-10', $this->ben, $this->ann);
        $this->assertSame($this->ben->id, $this->owner($file));

        $this->runOn(2027, 3, 11);
        $this->assertSame($this->ann->id, $this->owner($file), 'Ann is back on Mar 11');
        $this->runOn(2027, 3, 21);

        $this->assertSame($this->ann->id, $this->owner($file));
        $this->assertNull($file->fresh()->away_id);
        $this->assertNotContains('Handed to Cat Test while Ben Test is away until Mar 20', $this->eventTexts($file));
    }

    public function test_back_to_back_periods_in_creation_order_also_work()
    {
        $file = $this->fileOf($this->ann);
        Away::set($this->ann, '2027-03-01', '2027-03-10', $this->ben, $this->ann);
        Away::set($this->ben, '2027-03-11', '2027-03-20', $this->cat, $this->ben);

        $this->runOn(2027, 3, 11);
        $this->assertSame($this->ann->id, $this->owner($file));
        $this->runOn(2027, 3, 21);
        $this->assertSame($this->ann->id, $this->owner($file));
    }

    public function test_one_late_run_that_ends_and_starts_together_still_returns_the_file()
    {
        $file = $this->fileOf($this->ann);
        $benOwn = $this->fileOf($this->ben);
        Away::set($this->ben, '2027-03-11', '2027-03-20', $this->cat, $this->ben);
        Away::set($this->ann, '2027-03-01', '2027-03-10', $this->ben, $this->ann);

        $this->assertSame(['started' => 1, 'ended' => 1], $this->runOn(2027, 3, 12));

        $this->assertSame($this->ann->id, $this->owner($file));
        $this->assertSame($this->cat->id, $this->owner($benOwn));
    }

    // Chains (a holder goes away while holding someone else's file)

    public function test_a_chain_keeps_the_true_owner_and_never_hands_back_to_someone_away()
    {
        $file = $this->fileOf($this->ann);
        Away::set($this->ann, '2027-03-01', '2027-03-20', $this->ben, $this->ann);
        $this->rawRecord($this->ben, '2027-03-05', '2027-03-10', $this->cat);

        $this->runOn(2027, 3, 5);
        $this->assertSame($this->cat->id, $this->owner($file));
        $this->assertSame($this->ann->id, (int) $file->fresh()->away_original_owner_id, 'the true owner is kept');

        $this->runOn(2027, 3, 11);
        $this->assertSame($this->ben->id, $this->owner($file), 'Ann is still away, so it goes back to Ben, who covers for her');
        $this->assertSame($this->ann->id, (int) $file->fresh()->away_original_owner_id);

        $this->runOn(2027, 3, 21);
        $this->assertSame($this->ann->id, $this->owner($file));
        $this->assertNull($file->fresh()->away_id);
        $this->assertNull($file->fresh()->away_original_owner_id);
    }

    public function test_when_the_true_owner_returns_first_the_file_comes_straight_back()
    {
        $file = $this->fileOf($this->ann);
        Away::set($this->ann, '2027-03-01', '2027-03-08', $this->ben, $this->ann);
        $this->rawRecord($this->ben, '2027-03-05', '2027-03-20', $this->cat);

        $this->runOn(2027, 3, 5);
        $this->assertSame($this->cat->id, $this->owner($file));

        $this->runOn(2027, 3, 9);
        $this->assertSame($this->ann->id, $this->owner($file));
        $this->assertNull($file->fresh()->away_id);

        $this->runOn(2027, 3, 21);
        $this->assertSame($this->ann->id, $this->owner($file));
    }

    public function test_clearing_the_middle_of_a_chain_gives_the_file_to_the_next_holder()
    {
        $file = $this->fileOf($this->ann);
        Away::set($this->ann, '2027-03-01', '2027-03-20', $this->ben, $this->ann);
        $rb = $this->rawRecord($this->ben, '2027-03-01', '2027-03-10', $this->cat);
        $this->runOn(2027, 3, 2);
        $this->assertSame($this->cat->id, $this->owner($file));

        Away::clear(Away::find($rb), $this->ben);

        $this->assertSame($this->ben->id, $this->owner($file));
        $this->assertNotNull($file->fresh()->away_id);
    }

    // M2: "see only assigned" owners

    public function test_a_see_only_assigned_owner_gets_files_back()
    {
        $rita = $this->restricted([$this->mb], 'Rita');
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        $file = ClientFile::fileFor($conv->id);
        $conv->setUser($rita->id);
        $conv->save();
        FileService::take($file, $rita);
        Away::set($rita, '2027-03-01', '2027-03-02', $this->ben, $rita);
        $this->assertSame($this->ben->id, $this->owner($file));
        $this->assertSame($this->ben->id, (int) $conv->fresh()->user_id);

        $this->runOn(2027, 3, 3);

        $this->assertSame($rita->id, $this->owner($file));
        $this->assertSame($rita->id, (int) $conv->fresh()->user_id);
        $this->assertTrue(FileService::canAccess($file->fresh(), \App\User::find($rita->id)));
    }

    public function test_a_see_only_assigned_owner_who_lost_the_mailbox_does_not_get_them_back()
    {
        $rita = $this->restricted([$this->mb], 'Rita');
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        $file = ClientFile::fileFor($conv->id);
        $conv->setUser($rita->id);
        $conv->save();
        FileService::take($file, $rita);
        Away::set($rita, '2027-03-01', '2027-03-02', $this->ben, $rita);
        $this->mb->users()->detach($rita->id);

        $this->runOn(2027, 3, 3);

        $this->assertSame($this->ben->id, $this->owner($file));
        $this->assertSame($this->ben->id, (int) $conv->fresh()->user_id);
        $this->assertContains('Stays with Ben Test: Rita Test cannot open every conversation in this file', $this->eventTexts($file));
    }

    public function test_a_disabled_see_only_assigned_owner_does_not_get_them_back()
    {
        $rita = $this->restricted([$this->mb], 'Rita');
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        $file = ClientFile::fileFor($conv->id);
        $conv->setUser($rita->id);
        $conv->save();
        FileService::take($file, $rita);
        Away::set($rita, '2027-03-01', '2027-03-02', $this->ben, $rita);
        \DB::table('users')->where('id', $rita->id)->update(['status' => \App\User::STATUS_DISABLED]);

        $this->runOn(2027, 3, 3);

        $this->assertSame($this->ben->id, $this->owner($file));
    }

    // L5: one short lock per file

    public function test_sync_takes_the_assignment_lock_once_per_file_not_for_the_whole_batch()
    {
        $this->fileOf($this->ann);
        $this->fileOf($this->ann);
        Away::set($this->ann, '2027-03-03', '2027-03-05', $this->ben, $this->ann);
        $base = \DB::transactionLevel();
        $levels = [];
        Assigner::$afterLock = function () use (&$levels) {
            $levels[] = \DB::transactionLevel();
        };

        $this->runOn(2027, 3, 3);

        $this->assertCount(2, $levels);
        $this->assertSame([$base + 1, $base + 1], $levels);
    }

    // L8: double submit

    public function test_set_locks_the_persons_row_before_looking_for_an_open_record()
    {
        \DB::enableQueryLog();
        \DB::flushQueryLog();

        Away::set($this->ann, '2027-03-05', '2027-03-08', $this->ben, $this->ann);

        $sql = array_column(\DB::getQueryLog(), 'query');
        \DB::disableQueryLog();
        $lock = $insert = null;
        foreach ($sql as $i => $q) {
            if ($lock === null && stripos($q, 'users') !== false && stripos($q, 'for update') !== false) {
                $lock = $i;
            }
            if ($insert === null && stripos($q, 'insert into') === 0 && stripos($q, 'cf_away') !== false) {
                $insert = $i;
            }
        }
        $this->assertNotNull($lock, 'No row lock on the person');
        $this->assertLessThan($insert, $lock);
    }

    public function test_submitting_twice_leaves_one_open_record()
    {
        Away::set($this->ann, '2027-03-05', '2027-03-08', $this->ben, $this->ann);
        Away::set($this->ann, '2027-03-05', '2027-03-08', $this->ben, $this->ann);

        $this->assertSame(1, \DB::table('cf_away')->where('user_id', $this->ann->id)->whereNull('ended_at')->count());
    }
}

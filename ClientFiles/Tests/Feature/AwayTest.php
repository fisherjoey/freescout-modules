<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Services\Away;
use Modules\ClientFiles\Services\DueDates;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Tests\TestCase;

/** Away and vacation. */
class AwayTest extends TestCase
{
    private $mb;
    private $admin;
    private $ivy;
    private $pat;

    protected function setUp(): void
    {
        parent::setUp();
        DueDates::$now = Carbon::create(2027, 3, 1, 9, 0, 0);
        $this->mb = $this->makeMailbox();
        $this->admin = $this->makeUser(true, 'Boss');
        $this->ivy = $this->agent([$this->mb], 'Ivy');
        $this->pat = $this->agent([$this->mb], 'Pat');
    }

    private function ctl()
    {
        return $this->app->make(ClientFilesController::class);
    }

    /** An open file owned by $owner. */
    private function fileOwnedBy($owner)
    {
        $file = ClientFile::fileFor($this->incoming($this->mb, $this->makeCustomer())->id);
        FileService::take($file, $owner);
        return $file->fresh();
    }

    private function away($user, $from, $to, $delegate, $actor = null)
    {
        return Away::set($user, $from, $to, $delegate, $actor ?: $user);
    }

    private function convOwners($file)
    {
        return $file->conversationIds()->map(function ($id) {
            return (int) \App\Conversation::find($id)->user_id;
        })->unique()->values()->all();
    }

    private function expectDomain($text, callable $fn)
    {
        try {
            $fn();
        } catch (\DomainException $e) {
            $this->assertStringContainsString($text, $e->getMessage());
            return;
        }
        $this->fail('Expected: ' . $text);
    }

    private function expectHttp($code, callable $fn)
    {
        try {
            $fn();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame($code, $e->getStatusCode());
            return;
        }
        $this->fail('Expected HTTP ' . $code);
    }

    // Hand-over

    public function test_marking_away_today_hands_open_files_to_the_delegate_at_once()
    {
        $a = $this->fileOwnedBy($this->ivy);
        $b = $this->fileOwnedBy($this->ivy);
        $done = $this->fileOwnedBy($this->ivy);
        FileService::moveStage($done, Stage::where('is_final', 1)->first(), $this->admin);
        FileService::take($done->fresh(), $this->ivy);
        $hooks = $this->recordHooks();

        $r = $this->away($this->ivy, '2027-03-01', '2027-03-10', $this->pat);

        $this->assertSame(2, $r['moved']);
        foreach ([$a, $b] as $f) {
            $f = $f->fresh();
            $this->assertSame($this->pat->id, (int) $f->owner_user_id);
            $this->assertSame($this->ivy->id, (int) $f->away_original_owner_id);
            $this->assertSame((int) $r['record']->id, (int) $f->away_id);
            $this->assertSame([$this->pat->id], $this->convOwners($f));
            $this->assertContains('Handed to Pat Test while Ivy Test is away until Mar 10', $this->eventTexts($f));
        }
        $this->assertSame($this->ivy->id, (int) $done->fresh()->owner_user_id);
        $owners = $this->hooksNamed($hooks, 'clientfiles.owner_changed');
        $this->assertCount(2, $owners);
        $this->assertSame([$this->ivy->id, $this->pat->id, $this->ivy->id], [$owners[0][1], $owners[0][2], $owners[0][3]->id]);
    }

    public function test_a_planned_absence_moves_nothing_until_its_first_day()
    {
        $file = $this->fileOwnedBy($this->ivy);

        $r = $this->away($this->ivy, '2027-03-05', '2027-03-10', $this->pat);
        $this->assertSame(0, $r['moved']);
        $this->assertNull($r['record']->started_at);
        $this->assertSame(['started' => 0, 'ended' => 0], Away::sync());
        $this->assertSame($this->ivy->id, (int) $file->fresh()->owner_user_id);
        $this->assertNull(Away::of($this->ivy->id));

        DueDates::$now = Carbon::create(2027, 3, 5, 0, 10);
        $this->assertSame(['started' => 1, 'ended' => 0], Away::sync());

        $this->assertSame($this->pat->id, (int) $file->fresh()->owner_user_id);
        $this->assertNotNull(Away::of($this->ivy->id));
        $this->assertSame(['started' => 0, 'ended' => 0], Away::sync());
    }

    public function test_the_day_after_the_last_day_files_go_back()
    {
        $file = $this->fileOwnedBy($this->ivy);
        $this->away($this->ivy, '2027-03-01', '2027-03-10', $this->pat);

        DueDates::$now = Carbon::create(2027, 3, 10, 23, 0);
        $this->assertSame(['started' => 0, 'ended' => 0], Away::sync());
        $this->assertSame($this->pat->id, (int) $file->fresh()->owner_user_id);

        $hooks = $this->recordHooks();
        DueDates::$now = Carbon::create(2027, 3, 11, 0, 5);
        $this->assertSame(['started' => 0, 'ended' => 1], Away::sync());

        $file = $file->fresh();
        $this->assertSame($this->ivy->id, (int) $file->owner_user_id);
        $this->assertNull($file->away_original_owner_id);
        $this->assertNull($file->away_id);
        $this->assertSame([$this->ivy->id], $this->convOwners($file));
        $this->assertContains('Handed back to Ivy Test (back from away)', $this->eventTexts($file));
        $owners = $this->hooksNamed($hooks, 'clientfiles.owner_changed');
        $this->assertSame([[$this->pat->id, $this->ivy->id, null]], array_map(function ($o) {
            return [$o[1], $o[2], $o[3]];
        }, $owners));
    }

    public function test_clearing_early_hands_files_back_at_once()
    {
        $file = $this->fileOwnedBy($this->ivy);
        $r = $this->away($this->ivy, '2027-03-01', '2027-03-20', $this->pat);

        $back = Away::clear($r['record'], $this->ivy);

        $this->assertSame(1, $back);
        $this->assertSame($this->ivy->id, (int) $file->fresh()->owner_user_id);
        $this->assertContains('Handed back to Ivy Test (away cleared)', $this->eventTexts($file));
        $this->assertNotNull(Away::find($r['record']->id)->ended_at);
        $this->assertNull(Away::of($this->ivy->id));
        $this->assertSame(0, Away::clear(Away::find($r['record']->id), $this->ivy));
    }

    public function test_a_file_someone_else_took_meanwhile_stays_with_them()
    {
        $file = $this->fileOwnedBy($this->ivy);
        $r = $this->away($this->ivy, '2027-03-01', '2027-03-20', $this->pat);
        $rey = $this->agent([$this->mb], 'Rey');
        FileService::take($file->fresh(), $rey);

        Away::clear($r['record'], $this->ivy);

        $this->assertSame($rey->id, (int) $file->fresh()->owner_user_id);
        $this->assertNull($file->fresh()->away_id);
    }

    public function test_only_files_the_delegate_still_owns_go_back_even_if_markers_remain()
    {
        // Another module (or a direct edit) changed the owner without clearing the markers.
        $file = $this->fileOwnedBy($this->ivy);
        $r = $this->away($this->ivy, '2027-03-01', '2027-03-20', $this->pat);
        $rey = $this->agent([$this->mb], 'Rey');
        \DB::table('cf_files')->where('id', $file->id)->update(['owner_user_id' => $rey->id]);

        Away::clear($r['record'], $this->ivy);

        $this->assertSame($rey->id, (int) $file->fresh()->owner_user_id);
        $this->assertNull($file->fresh()->away_id);
        $this->assertNull($file->fresh()->away_original_owner_id);
    }

    public function test_a_stage_move_meanwhile_means_the_file_is_not_handed_back()
    {
        $file = $this->fileOwnedBy($this->ivy);
        $r = $this->away($this->ivy, '2027-03-01', '2027-03-20', $this->pat);
        $this->mode('Review', Stage::MODE_NAMED, [], $this->pat);
        FileService::moveStage($file->fresh(), $this->stage('Review'), $this->pat);
        $this->assertSame($this->pat->id, (int) $file->fresh()->owner_user_id);
        $this->assertNull($file->fresh()->away_id);

        Away::clear($r['record'], $this->ivy);

        $this->assertSame($this->pat->id, (int) $file->fresh()->owner_user_id);
    }

    public function test_files_stay_with_the_delegate_when_the_person_is_no_longer_active()
    {
        $file = $this->fileOwnedBy($this->ivy);
        $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat);
        $this->ivy->status = \App\User::STATUS_DISABLED;
        $this->ivy->save();

        DueDates::$now = Carbon::create(2027, 3, 6);
        Away::sync();

        $this->assertSame($this->pat->id, (int) $file->fresh()->owner_user_id);
        $this->assertNull($file->fresh()->away_id);
        $this->assertContains('Stays with Pat Test: Ivy Test is not active', $this->eventTexts($file));
    }

    public function test_files_stay_with_the_delegate_when_the_person_lost_access()
    {
        $file = $this->fileOwnedBy($this->ivy);
        $r = $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat);
        $this->mb->users()->detach($this->ivy->id);

        Away::clear($r['record'], $this->admin);

        $this->assertSame($this->pat->id, (int) $file->fresh()->owner_user_id);
        $this->assertContains('Stays with Pat Test: Ivy Test cannot open every conversation in this file', $this->eventTexts($file));
        $this->assertSame([$this->pat->id], $this->convOwners($file));
    }

    public function test_a_delegate_who_cannot_open_the_files_is_refused_up_front()
    {
        $file = $this->fileOwnedBy($this->ivy);
        $outsider = $this->agent([$this->makeMailbox()], 'Out');

        $this->expectDomain('Out Test cannot open 1 of Ivy Test\'s open files', function () use ($outsider) {
            $this->away($this->ivy, '2027-03-01', '2027-03-05', $outsider);
        });

        $this->assertSame(0, \DB::table('cf_away')->count());
        $this->assertSame($this->ivy->id, (int) $file->fresh()->owner_user_id);
    }

    public function test_when_a_planned_absence_starts_files_the_delegate_cannot_open_stay_and_say_why()
    {
        $this->away($this->ivy, '2027-03-03', '2027-03-05', $this->pat);
        $other = $this->makeMailbox();
        $other->users()->attach($this->ivy->id);
        $mine = $this->fileOwnedBy($this->ivy);
        $theirs = ClientFile::fileFor($this->incoming($other, $this->makeCustomer())->id);
        FileService::take($theirs, $this->ivy);

        DueDates::$now = Carbon::create(2027, 3, 3);
        Away::sync();

        $this->assertSame($this->pat->id, (int) $mine->fresh()->owner_user_id);
        $this->assertSame($this->ivy->id, (int) $theirs->fresh()->owner_user_id);
        $this->assertNotContains($this->pat->id, $this->convOwners($theirs->fresh()));
        $this->assertContains('Not handed over while Ivy Test is away until Mar 5: Pat Test cannot open every conversation in this file', $this->eventTexts($theirs));
    }

    public function test_the_dates_and_delegate_are_checked()
    {
        $this->expectDomain('comes before the first', function () {
            $this->away($this->ivy, '2027-03-10', '2027-03-05', $this->pat);
        });
        $this->expectDomain('already over', function () {
            $this->away($this->ivy, '2027-02-01', '2027-02-10', $this->pat);
        });
        $this->expectDomain('Enter both dates', function () {
            $this->away($this->ivy, '2027-03-01', 'next week', $this->pat);
        });
        $this->expectDomain('at most a year', function () {
            $this->away($this->ivy, '2027-03-01', '2028-04-01', $this->pat);
        });
        $this->expectDomain('Start within a year', function () {
            $this->away($this->ivy, '2028-03-05', '2028-03-10', $this->pat);
        });
        $this->expectDomain('Pick someone else', function () {
            $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->ivy);
        });
        $this->expectDomain('Pick an active person', function () {
            $this->away($this->ivy, '2027-03-01', '2027-03-05', null);
        });
        $this->pat->status = \App\User::STATUS_DISABLED;
        $this->pat->save();
        $this->expectDomain('Pick an active person', function () {
            $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat);
        });
        $this->assertSame(0, \DB::table('cf_away')->count());
    }

    public function test_a_delegate_who_is_away_then_too_is_refused_and_so_is_a_busy_delegate_going_away()
    {
        $rey = $this->agent([$this->mb], 'Rey');
        $this->away($this->pat, '2027-03-04', '2027-03-08', $rey);

        $this->expectDomain('Pat Test is away then too (Mar 4 to Mar 8)', function () {
            $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat);
        });
        $this->expectDomain("Rey Test is looking after someone else's files then", function () use ($rey) {
            $this->away($rey, '2027-03-06', '2027-03-07', $this->ivy);
        });
        $this->away($this->ivy, '2027-03-09', '2027-03-12', $this->pat);
        $this->assertSame(2, \DB::table('cf_away')->count());
    }

    public function test_marking_away_again_replaces_the_previous_record()
    {
        $rey = $this->agent([$this->mb], 'Rey');
        $file = $this->fileOwnedBy($this->ivy);
        $first = $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat)['record'];

        $second = $this->away($this->ivy, '2027-03-01', '2027-03-09', $rey)['record'];

        $this->assertNotNull(Away::find($first->id)->ended_at);
        $this->assertSame((int) $second->id, (int) Away::openRecordOf($this->ivy->id)->id);
        $this->assertSame($rey->id, (int) $file->fresh()->owner_user_id);
        $this->assertSame($this->ivy->id, (int) $file->fresh()->away_original_owner_id);
    }

    // New assignments skip people who are away

    public function test_round_robin_skips_someone_away_and_says_so()
    {
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$this->ivy, $this->pat]);
        $rey = $this->agent([$this->mb], 'Rey');
        $this->away($this->ivy, '2027-03-01', '2027-03-05', $rey);
        $file = ClientFile::fileFor($this->incoming($this->mb, $this->makeCustomer())->id);

        $file = FileService::moveStage($file, $this->stage('Prep'), $this->admin)->fresh();

        $this->assertSame($this->pat->id, (int) $file->owner_user_id);
        $this->assertContains('Skipped Ivy Test (away until Mar 5)', $this->eventTexts($file));
    }

    public function test_a_rotation_where_everyone_is_away_goes_to_the_delegate()
    {
        $this->mode('Prep', Stage::MODE_LEAST_LOADED, [$this->ivy]);
        $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat);
        $file = ClientFile::fileFor($this->incoming($this->mb, $this->makeCustomer())->id);

        $file = FileService::moveStage($file, $this->stage('Prep'), $this->admin)->fresh();

        $this->assertSame($this->pat->id, (int) $file->owner_user_id);
        $this->assertContains("Assigned to Pat Test, who looks after Ivy Test's files", $this->eventTexts($file));
    }

    public function test_someone_away_only_later_still_gets_files_today()
    {
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$this->ivy]);
        $this->away($this->ivy, '2027-03-04', '2027-03-05', $this->pat);
        $file = ClientFile::fileFor($this->incoming($this->mb, $this->makeCustomer())->id);

        $file = FileService::moveStage($file, $this->stage('Prep'), $this->admin)->fresh();

        $this->assertSame($this->ivy->id, (int) $file->owner_user_id);
    }

    public function test_a_named_person_away_hands_new_files_to_their_delegate()
    {
        $this->mode('Intake', Stage::MODE_NAMED, [], $this->ivy);
        $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat);
        $file = ClientFile::fileFor($this->incoming($this->mb, $this->makeCustomer())->id);
        $hooks = $this->recordHooks();

        $file = FileService::moveStage($file, $this->stage('Intake'), $this->admin)->fresh();

        $this->assertSame($this->pat->id, (int) $file->owner_user_id);
        $this->assertSame([$this->pat->id], $this->convOwners($file));
        $this->assertContains('Named person Ivy Test is away until Mar 5; given to Pat Test, who looks after their files', $this->eventTexts($file));
        $this->assertSame($this->pat->id, $this->hooksNamed($hooks, 'clientfiles.owner_changed')[0][2]);
    }

    public function test_a_named_person_away_whose_delegate_cannot_open_the_file_leaves_it_in_the_pool()
    {
        $outsider = $this->agent([$this->makeMailbox()], 'Out');
        $this->mode('Intake', Stage::MODE_NAMED, [], $this->ivy);
        $this->away($this->ivy, '2027-03-01', '2027-03-05', $outsider);
        $file = ClientFile::fileFor($this->incoming($this->mb, $this->makeCustomer())->id);

        $file = FileService::moveStage($file, $this->stage('Intake'), $this->admin)->fresh();

        $this->assertNull($file->owner_user_id);
        $this->assertNotContains($outsider->id, $this->convOwners($file));
        $this->assertContains('Named person Ivy Test is away until Mar 5 and Out Test cannot take it; left in the pool', $this->eventTexts($file));
    }

    public function test_last_years_preparer_who_is_away_is_skipped()
    {
        \DB::table('cf_stages')->where('name', 'Prep')->update(['prefer_previous_owner' => 1]);
        $cust = $this->makeCustomer();
        $old = ClientFile::fileFor($this->incoming($this->mb, $cust)->id);
        $old = FileService::moveStage($old, $this->stage('Prep'), $this->admin)->fresh();
        FileService::take($old, $this->ivy);
        FileService::moveStage($old->fresh(), Stage::where('is_final', 1)->first(), $this->admin);
        $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat);
        $new = ClientFile::fileFor($this->incoming($this->mb, $cust)->id);

        $new = FileService::moveStage($new, $this->stage('Prep'), $this->admin)->fresh();

        $this->assertNull($new->owner_user_id);
        $this->assertContains("Last year's preparer is not available (away until Mar 5), handed to the pool", $this->eventTexts($new));
    }

    public function test_hand_overs_take_the_assignment_lock()
    {
        $this->fileOwnedBy($this->ivy);
        \DB::enableQueryLog();
        \DB::flushQueryLog();

        $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat);

        $sql = array_column(\DB::getQueryLog(), 'query');
        \DB::disableQueryLog();
        $lock = $store = null;
        foreach ($sql as $i => $q) {
            if ($lock === null && stripos($q, 'cf_counters') !== false && stripos($q, 'for update') !== false) {
                $lock = $i;
            }
            if ($store === null && stripos($q, 'update') === 0 && stripos($q, 'cf_files') !== false && stripos($q, 'away_original_owner_id') !== false) {
                $store = $i;
            }
        }
        $this->assertNotNull($lock);
        $this->assertNotNull($store);
        $this->assertLessThan($store, $lock);
    }

    // Controller

    private function json($response)
    {
        return [$response->getStatusCode(), json_decode($response->getContent(), true)];
    }

    public function test_people_mark_themselves_away_and_get_a_plain_message()
    {
        $this->fileOwnedBy($this->ivy);
        \Auth::login($this->ivy);

        [$code, $body] = $this->json($this->ctl()->awaySet(Request::create('/', 'POST', [
            'starts_on' => '2027-03-01', 'ends_on' => '2027-03-05', 'delegate_user_id' => (string) $this->pat->id,
        ])));

        $this->assertSame(200, $code);
        $this->assertSame('You are away from Mar 1 to Mar 5. 1 file was handed to Pat Test.', $body['msg']);
        $this->assertSame($this->ivy->id, (int) Away::of($this->ivy->id)->user_id);
        $this->assertSame($this->ivy->id, (int) Away::of($this->ivy->id)->created_by_user_id);
    }

    public function test_only_admins_mark_someone_else_away_or_clear_their_record()
    {
        \Auth::login($this->ivy);
        $this->expectHttp(403, function () {
            $this->ctl()->awaySet(Request::create('/', 'POST', ['user_id' => (string) $this->pat->id,
                'starts_on' => '2027-03-01', 'ends_on' => '2027-03-05', 'delegate_user_id' => (string) $this->ivy->id]));
        });
        $this->assertNull(Away::of($this->pat->id));

        \Auth::login($this->admin);
        [$code, $body] = $this->json($this->ctl()->awaySet(Request::create('/', 'POST', ['user_id' => (string) $this->pat->id,
            'starts_on' => '2027-03-01', 'ends_on' => '2027-03-05', 'delegate_user_id' => (string) $this->ivy->id])));
        $this->assertSame(200, $code);
        $this->assertStringStartsWith('Pat Test is away from Mar 1 to Mar 5.', $body['msg']);
        $rec = Away::of($this->pat->id);

        \Auth::login($this->ivy);
        $this->expectHttp(403, function () use ($rec) {
            $this->ctl()->awayClear($rec->id);
        });
        $this->assertNull(Away::find($rec->id)->ended_at);

        \Auth::login($this->pat);
        [$code, $body] = $this->json($this->ctl()->awayClear($rec->id));
        $this->assertSame(200, $code);
        $this->assertSame('Away cleared. 0 files went back.', $body['msg']);
    }

    public function test_bad_away_input_is_a_422_with_a_message_or_plain_422_for_arrays()
    {
        \Auth::login($this->ivy);
        [$code, $body] = $this->json($this->ctl()->awaySet(Request::create('/', 'POST', [
            'starts_on' => '2027-03-05', 'ends_on' => '2027-03-01', 'delegate_user_id' => (string) $this->pat->id])));
        $this->assertSame(422, $code);
        $this->assertSame('The last day away comes before the first.', $body['msg']);
        [$code, $body] = $this->json($this->ctl()->awaySet(Request::create('/', 'POST', [
            'starts_on' => '2027-03-01', 'ends_on' => '2027-03-03', 'delegate_user_id' => ''])));
        $this->assertSame('Pick an active person to look after the files.', $body['msg']);
        foreach ([['starts_on' => ['2027-03-01']], ['ends_on' => ['x']], ['delegate_user_id' => [(string) $this->pat->id]],
            ['user_id' => [(string) $this->ivy->id]], ['delegate_user_id' => '1x']] as $bad) {
            $data = $bad + ['starts_on' => '2027-03-01', 'ends_on' => '2027-03-03', 'delegate_user_id' => (string) $this->pat->id];
            $this->expectHttp(422, function () use ($data) {
                $this->ctl()->awaySet(Request::create('/', 'POST', $data));
            });
        }
        $this->assertSame(0, \DB::table('cf_away')->count());
    }

    // Screens

    private function boardHtml(array $query = [])
    {
        $req = $this->bindRequest(Request::create('/client-files', 'GET', $query), 'clientfiles.board');
        return $this->ctl()->board($req)->render();
    }

    public function test_cards_and_the_bar_say_who_is_away_and_who_is_covering()
    {
        $rey = $this->agent([$this->mb], 'Rey');
        $covered = $this->fileOwnedBy($this->ivy);
        $owned = $this->fileOwnedBy($this->pat);
        $this->away($this->ivy, '2027-03-01', '2027-03-29', $rey);
        $this->away($this->pat, '2027-03-01', '2027-03-02', $rey);
        \Auth::login($this->admin);

        $html = $this->boardHtml();

        $this->assertTrue((bool) preg_match('/data-file="' . $owned->id . '">(.*?)<\/li>/s', $html, $m));
        $this->assertStringContainsString('Rey Test', $m[1]);
        $this->assertStringContainsString('Covering for Pat Test', $m[1]);
        $this->assertTrue((bool) preg_match('/data-file="' . $covered->id . '">(.*?)<\/li>/s', $html, $m));
        $this->assertStringContainsString('Covering for Ivy Test', $m[1]);

        // A card whose owner is away shows the chip next to the owner.
        DueDates::$now = Carbon::create(2027, 3, 1, 9);
        \DB::table('cf_files')->where('id', $owned->id)->update(['owner_user_id' => $this->ivy->id]);
        $html = $this->boardHtml();
        $this->assertTrue((bool) preg_match('/data-file="' . $owned->id . '">(.*?)<\/li>/s', $html, $m));
        $this->assertMatchesRegularExpression('/Ivy Test<\/span><\/span>\s*<span class="cf-chip cf-chip-amber cf-away-chip"><span[^>]*><\/span>Away until Mar 29<\/span>/', $m[1]);

        $conv = \App\Conversation::find($owned->conversationIds()->first());
        $bar = ClientFilesController::barHtml($conv);
        $this->assertStringContainsString('Away until Mar 29', $bar);
        $bar2 = ClientFilesController::barHtml(\App\Conversation::find($covered->conversationIds()->first()));
        $this->assertStringContainsString('Covering for Ivy Test', $bar2);
    }

    public function test_the_away_panel_for_staff_and_admins_escapes_names()
    {
        \DB::table('users')->where('id', $this->pat->id)->update(['first_name' => '<b>Pat</b>']);
        $this->away($this->ivy, '2027-03-01', '2027-03-05', \App\User::find($this->pat->id));

        \Auth::login($this->ivy);
        $html = $this->boardHtml(['away' => '1']);
        $this->assertMatchesRegularExpression('/<section class="cf-away-panel" id="cf-away" aria-labelledby="cf-away-title"\s*>/', $html);
        $this->assertStringContainsString('You are away from Mar 1 to Mar 5.', $html);
        $this->assertStringContainsString('&lt;b&gt;Pat&lt;/b&gt; Test looks after your files.', $html);
        $this->assertStringContainsString('I am back', $html);
        $this->assertStringContainsString('Away until Mar 5</button>', $html);
        $this->assertStringNotContainsString('name="user_id"', $html);
        $this->assertStringNotContainsString('<b>Pat', $html);

        \Auth::login($this->admin);
        ClientFilesController::resetOnce();
        $html = $this->boardHtml();
        $this->assertMatchesRegularExpression('/<section class="cf-away-panel" id="cf-away" aria-labelledby="cf-away-title"\s+hidden\s*>/', $html);
        $this->assertStringContainsString('name="user_id"', $html);
        $this->assertStringContainsString('Away now and planned', $html);
        $this->assertStringContainsString('End now', $html);
        $this->assertStringNotContainsString('<b>Pat', $html);
    }

    public function test_the_user_menu_links_to_the_away_panel()
    {
        \Auth::login($this->ivy);
        $this->assertStringContainsString('>Away or on vacation</a>', \Modules\ClientFiles\Providers\ClientFilesServiceProvider::awayMenuHtml());
        $this->assertStringContainsString('client-files?away=1#cf-away', \Modules\ClientFiles\Providers\ClientFilesServiceProvider::awayMenuHtml());

        $this->away($this->ivy, '2027-03-01', '2027-03-05', $this->pat);
        ob_start();
        \Eventy::action('menu_right.user.after_profile');
        $html = ob_get_clean();
        $this->assertStringContainsString('>Away until Mar 5</a>', $html);
    }

    // Scheduling

    public function test_the_sync_command_is_scheduled_every_fifteen_minutes()
    {
        $found = [];
        foreach (app(\Illuminate\Console\Scheduling\Schedule::class)->events() as $e) {
            if (strpos((string) $e->command, 'clientfiles:away-sync') !== false) {
                $found[] = $e->expression;
            }
        }
        $this->assertSame(['*/15 * * * * *'], $found);
    }

    public function test_the_command_and_the_board_both_run_the_sync()
    {
        $file = $this->fileOwnedBy($this->ivy);
        $this->away($this->ivy, '2027-03-03', '2027-03-05', $this->pat);
        DueDates::$now = Carbon::create(2027, 3, 3, 8);

        \Artisan::call('clientfiles:away-sync');
        $this->assertStringContainsString('started: 1', \Artisan::output());
        $this->assertSame($this->pat->id, (int) $file->fresh()->owner_user_id);

        DueDates::$now = Carbon::create(2027, 3, 6, 8);
        \Auth::login($this->admin);
        $this->boardHtml();
        $this->assertSame($this->ivy->id, (int) $file->fresh()->owner_user_id);
    }
}

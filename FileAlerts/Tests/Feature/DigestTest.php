<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Services\Digest;
use Modules\FileAlerts\Tests\TestCase;

/** Feature B: what goes on each person's daily list, in which order, and when nothing is sent. */
class DigestTest extends TestCase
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
        // Today is Tuesday 2026-12-08 in Edmonton.
    }

    private function mine(array $o = [])
    {
        return $this->file($o['stage'] ?? $this->prep, array_merge(['mailbox' => $this->mb, 'owner' => $this->ann], $o));
    }

    /** Ann's list as the email job carries it. */
    private function annList()
    {
        Digest::runScheduled();
        $jobs = array_values(array_filter($this->emails(SendAlertEmail::DIGEST), function ($j) {
            return $j->user_id === $this->ann->id;
        }));
        return $jobs ? $jobs[0]->payload : null;
    }

    private function ids($payload)
    {
        return array_column($payload['items'], 'id');
    }

    public function test_due_yesterday_is_late_and_due_today_is_not()
    {
        $late = $this->mine(['due' => '2026-12-07']);
        $today = $this->mine(['due' => '2026-12-08']);
        $p = $this->annList();
        $byId = array_column($p['items'], null, 'id');
        $this->assertSame('late', $byId[$late->id]['primary']);
        $this->assertSame(1, $byId[$late->id]['late_days']);
        $this->assertSame('due_soon', $byId[$today->id]['primary']);
        $this->assertSame(0, $byId[$today->id]['due_in']);
        $this->assertSame(['late' => 1, 'due_soon' => 1, 'stuck' => 0], $p['counts']);
    }

    public function test_due_within_seven_days_is_due_soon_and_eight_is_not_listed()
    {
        $seven = $this->mine(['due' => '2026-12-15']);
        $this->mine(['due' => '2026-12-16']);
        $p = $this->annList();
        $this->assertSame([$seven->id], $this->ids($p));
    }

    public function test_final_stage_and_closed_files_are_never_listed()
    {
        $done = $this->stage('Complete', 'pool', ['final' => true]);
        $this->mine(['stage' => $done, 'due' => '2026-11-01']);
        $this->mine(['due' => '2026-11-01', 'closed' => true]);
        $this->assertNull($this->annList());
    }

    public function test_stuck_means_more_whole_days_than_the_limit()
    {
        $this->mine(['stage_days' => 5]);
        $six = $this->mine(['stage_days' => 6]);
        $p = $this->annList();
        $this->assertSame([$six->id], $this->ids($p));
        $this->assertTrue($p['items'][0]['stuck']);
        $this->assertSame(5, $p['items'][0]['threshold']);
        $this->assertSame(['In Prep for 6 days (limit 5)'], Digest::reasons($p['items'][0]));
    }

    public function test_default_limit_comes_from_the_settings()
    {
        \Option::set('filealerts.default_days', '2');
        $three = $this->mine(['stage_days' => 3]);
        $this->assertSame([$three->id], $this->ids($this->annList()));
    }

    public function test_stage_override_raises_the_limit_or_turns_it_off()
    {
        $review = $this->stage('Review', 'pool');
        $signing = $this->stage('Signing', 'pool');
        \DB::table('fa_stage_thresholds')->insert([['stage_id' => $review->id, 'days' => 10], ['stage_id' => $signing->id, 'days' => 0]]);
        $this->mine(['stage' => $review, 'stage_days' => 8]);
        $long = $this->mine(['stage' => $review, 'stage_days' => 11]);
        $this->mine(['stage' => $signing, 'stage_days' => 300]);
        $p = $this->annList();
        $this->assertSame([$long->id], $this->ids($p));
        $this->assertSame(10, $p['items'][0]['threshold']);
    }

    public function test_waiting_on_the_client_too_long_is_listed()
    {
        if (!\Schema::hasColumn('cf_files', 'waiting_since')) {
            $this->markTestSkipped('No waiting_since column.');
        }
        $w = $this->mine(['stage_days' => 1, 'waiting_days' => 9]);
        $p = $this->annList();
        $this->assertSame([$w->id], $this->ids($p));
        $this->assertSame(['Waiting on the client for 9 days'], Digest::reasons($p['items'][0]));
    }

    public function test_stage_history_entry_is_preferred_over_stage_changed_at()
    {
        $f = $this->mine(['stage_days' => 1]);
        \DB::table('cf_stage_history')->insert([
            ['file_id' => $f->id, 'stage_id' => $this->prep->id, 'entered_at' => $this->local('2026-11-20 09:00'), 'left_at' => $this->local('2026-11-21 09:00')],
            ['file_id' => $f->id, 'stage_id' => $this->prep->id, 'entered_at' => $this->local('2026-11-28 09:00'), 'left_at' => null],
        ]);
        $p = $this->annList();
        $this->assertSame([$f->id], $this->ids($p));
        $this->assertSame(10, $p['items'][0]['stage_days']);
    }

    public function test_most_urgent_first()
    {
        $stuck_a = $this->mine(['stage_days' => 7]);
        $stuck_b = $this->mine(['stage_days' => 20]);
        $soon_far = $this->mine(['due' => '2026-12-14']);
        $soon_near = $this->mine(['due' => '2026-12-09']);
        $late_a = $this->mine(['due' => '2026-12-06']);
        $late_b = $this->mine(['due' => '2026-11-20', 'stage_days' => 30]);
        $p = $this->annList();
        $this->assertSame([$late_b->id, $late_a->id, $soon_near->id, $soon_far->id, $stuck_b->id, $stuck_a->id], $this->ids($p));
        $this->assertSame(['late' => 2, 'due_soon' => 2, 'stuck' => 2], $p['counts']);
        // A late file that is also stuck shows both reasons.
        $this->assertSame(['Late by 18 days', 'In Prep for 30 days (limit 5)'], Digest::reasons($p['items'][0]));
    }

    public function test_list_stops_at_25_and_says_how_many_more()
    {
        for ($i = 0; $i < 28; $i++) {
            $this->mine(['due' => '2026-12-01']);
        }
        $p = $this->annList();
        $this->assertCount(25, $p['items']);
        $this->assertSame(3, $p['more']);
        $this->assertSame(28, $p['total']);
    }

    public function test_only_the_persons_own_files_are_listed()
    {
        $bo = $this->agent([$this->mb], 'Bo');
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $bo, 'due' => '2026-12-01']);
        $this->file($this->prep, ['mailbox' => $this->mb, 'due' => '2026-12-01']); // unassigned
        $mine = $this->mine(['due' => '2026-12-02']);
        $p = $this->annList();
        $this->assertSame([$mine->id], $this->ids($p));
        $this->assertSame([$this->ann->id, $bo->id], $this->emailedIds(SendAlertEmail::DIGEST));
    }

    public function test_unassigned_pool_files_are_on_nobodys_daily_list()
    {
        $this->file($this->prep, ['mailbox' => $this->mb, 'due' => '2026-12-01']);
        $stats = Digest::runScheduled();
        $this->assertSame([], $this->emails(SendAlertEmail::DIGEST));
        $this->assertSame(0, $stats['daily_email']);
    }

    public function test_owner_who_cannot_open_the_file_does_not_see_it()
    {
        $other = $this->makeMailbox();
        $this->file($this->prep, ['mailbox' => $other, 'owner' => $this->ann, 'due' => '2026-12-01']);
        $this->assertNull($this->annList());
        $this->assertSame([], $this->bellJobs($this->ann));
    }

    public function test_nothing_to_report_sends_nothing_at_all()
    {
        $this->mine(['due' => '2027-03-01', 'stage_days' => 1]);
        $stats = Digest::runScheduled();
        $this->assertSame([], $this->emails());
        $this->assertSame([], $this->bellJobs());
        $this->assertSame(0, \DB::table('fa_digests')->count());
        $this->assertGreaterThanOrEqual(1, $stats['skipped']['nothing']);
    }

    public function test_running_twice_sends_one_list_per_person_per_day()
    {
        $this->mine(['due' => '2026-12-01']);
        $first = Digest::runScheduled();
        $this->clockAt('2026-12-08 10:05');
        $second = Digest::runScheduled();
        $this->assertSame([$this->ann->id], $this->emailedIds(SendAlertEmail::DIGEST));
        $this->assertCount(1, $this->bellJobs($this->ann));
        $this->assertSame(1, $first['daily_email']);
        $this->assertSame(0, $second['daily_email']);
        $this->assertSame(1, $second['skipped']['duplicate']);
        $this->assertSame(1, \DB::table('fa_digests')->where('user_id', $this->ann->id)->count());
    }

    public function test_next_day_sends_again()
    {
        $this->mine(['due' => '2026-12-01']);
        Digest::runScheduled();
        $this->clockAt('2026-12-09 07:30');
        Digest::runScheduled();
        $this->assertSame([$this->ann->id, $this->ann->id], $this->emailedIds(SendAlertEmail::DIGEST));
    }

    public function test_daily_switch_off_sends_no_lists()
    {
        \Option::set('filealerts.digest_enabled', '0');
        $this->mine(['due' => '2026-12-01']);
        $stats = Digest::runScheduled();
        $this->assertSame([], $this->emails());
        $this->assertContains('daily_off', $stats['notes']);
    }

    public function test_disabled_owner_gets_nothing()
    {
        $this->mine(['due' => '2026-12-01']);
        $this->ann->status = \App\User::STATUS_DISABLED;
        $this->ann->save();
        Digest::runScheduled();
        $this->assertSame([], $this->emails());
    }

    public function test_daily_bell_counts_and_links_to_the_most_urgent_file()
    {
        $this->mine(['stage_days' => 9]);
        $late = $this->mine(['due' => '2026-12-01']);
        Digest::runScheduled();
        $rows = $this->bell($this->ann);
        $this->assertCount(1, $rows);
        $data = json_decode($rows[0]->data, true);
        $this->assertSame(['type' => 'digest', 'late' => 1, 'due_soon' => 0, 'stuck' => 1], $data['data']['filealerts']);
        $conv = \DB::table('cf_file_conversations')->where('file_id', $late->id)->value('conversation_id');
        $this->assertSame((int) $conv, (int) $data['conversation_id']);
    }

    public function test_run_is_recorded_for_the_last_run_panel()
    {
        $this->mine(['due' => '2026-12-01']);
        $this->agent([$this->mb], 'Idle');
        $stats = Digest::runScheduled();
        $run = Digest::lastRun('scheduled');
        $this->assertSame($stats['run_id'], (int) $run->id);
        $this->assertSame(1, (int) $run->sent);
        $this->assertSame(array_sum($stats['skipped']), (int) $run->skipped);
        $this->assertNotNull($run->finished_at);
        $d = Digest::describe($run->stats);
        $this->assertSame(['Daily lists sent by email and shown in the bell: 1'], $d['sent']);
        $this->assertStringContainsString('People with nothing late, due soon or stuck: 1', implode(' ', $d['skipped']));
    }

    public function test_artisan_command_runs_the_digest()
    {
        $this->mine(['due' => '2026-12-01']);
        $code = \Artisan::call('filealerts:digest');
        $this->assertSame(0, $code);
        $this->assertSame([$this->ann->id], $this->emailedIds(SendAlertEmail::DIGEST));
        $this->assertStringContainsString('Daily lists: 1 by email', \Artisan::output());
    }

    public function test_command_is_scheduled_on_weekdays_at_half_past_seven()
    {
        $schedule = new \Illuminate\Console\Scheduling\Schedule();
        $schedule = \Eventy::filter('schedule', $schedule);
        $events = array_values(array_filter($schedule->events(), function ($e) {
            return strpos($e->command, 'filealerts:digest') !== false;
        }));
        $this->assertCount(1, $events);
        $this->assertSame('30 7 * * 1-5 *', $events[0]->expression);
    }
}

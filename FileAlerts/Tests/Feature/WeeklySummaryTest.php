<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Services\Digest;
use Modules\FileAlerts\Tests\TestCase;

/** Feature B: the Monday summary of all files for admins. */
class WeeklySummaryTest extends TestCase
{
    private $mb;
    private $boss;
    private $ann;
    private $bo;
    private $prep;
    private $review;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->boss = $this->admin('Boss');
        $this->ann = $this->agent([$this->mb], 'Ann');
        $this->bo = $this->agent([$this->mb], 'Bo');
        $this->prep = $this->stage('Prep', 'pool');
        $this->review = $this->stage('Review', 'pool');
        $this->clockAt('2026-12-07 07:30'); // Monday
    }

    private function seed()
    {
        $f = function ($stage, $owner, array $o) {
            return $this->file($stage, array_merge(['mailbox' => $this->mb, 'owner' => $owner], $o));
        };
        $f($this->prep, $this->ann, ['due' => '2026-12-01']);          // late
        $f($this->prep, $this->ann, ['due' => '2026-12-10']);          // due soon
        $f($this->prep, $this->bo, ['stage_days' => 8]);               // stuck
        $f($this->prep, $this->bo, ['stage_days' => 1]);               // fine
        $f($this->review, null, ['due' => '2026-11-30']);              // late, unassigned
        $f($this->review, null, ['stage_days' => 12, 'due' => '2026-12-09']); // due soon (most urgent reason), unassigned
        $f($this->review, $this->ann, ['stage_days' => 6]);            // stuck
    }

    private function weekly()
    {
        $jobs = $this->emails(SendAlertEmail::WEEKLY);
        return $jobs;
    }

    public function test_monday_run_sends_each_admin_one_summary_and_nobody_else()
    {
        $boss2 = $this->admin('Boss2');
        $this->seed();
        $stats = Digest::runScheduled();
        $this->assertSame([$this->boss->id, $boss2->id], $this->emailedIds(SendAlertEmail::WEEKLY));
        $this->assertSame(2, $stats['weekly']);
    }

    public function test_other_weekdays_send_no_summary()
    {
        $this->seed();
        $this->clockAt('2026-12-08 07:30');
        Digest::runScheduled();
        $this->assertSame([], $this->weekly());
        $this->assertNotEmpty($this->emails(SendAlertEmail::DIGEST), 'the daily lists still go');
    }

    public function test_summary_maths_per_stage_and_per_owner()
    {
        $this->seed();
        Digest::runScheduled();
        $p = $this->weekly()[0]->payload;
        $this->assertSame(['open' => 7, 'late' => 2, 'due_soon' => 2, 'stuck' => 2, 'flagged' => 6], $p['totals']);
        $stages = array_column($p['stages'], null, 'name');
        $this->assertSame(['name' => 'Prep', 'open' => 4, 'late' => 1, 'due_soon' => 1, 'stuck' => 1], $stages['Prep']);
        $this->assertSame(['name' => 'Review', 'open' => 3, 'late' => 1, 'due_soon' => 1, 'stuck' => 1], $stages['Review']);
        $this->assertSame(['Ann Test', 'Bo Test', 'Unassigned'], array_column($p['owners'], 'name'));
        $this->assertSame(['name' => 'Ann Test', 'open' => 3, 'late' => 1, 'due_soon' => 1, 'stuck' => 1], $p['owners'][0]);
        $this->assertSame(['name' => 'Bo Test', 'open' => 2, 'late' => 0, 'due_soon' => 0, 'stuck' => 1], $p['owners'][1]);
        $this->assertSame(['name' => 'Unassigned', 'open' => 2, 'late' => 1, 'due_soon' => 1, 'stuck' => 0], $p['owners'][2]);
    }

    public function test_worst_list_is_sorted_and_capped_at_15()
    {
        for ($i = 0; $i < 18; $i++) {
            $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => sprintf('2026-11-%02d', 10 + $i)]);
        }
        Digest::runScheduled();
        $p = $this->weekly()[0]->payload;
        $this->assertCount(15, $p['worst']);
        $this->assertSame(27, $p['worst'][0]['late_days']); // due Nov 10
        $this->assertSame(13, $p['worst'][14]['late_days']); // due Nov 24
        $this->assertSame(18, $p['totals']['late']);
    }

    public function test_unassigned_files_appear_in_the_summary_only()
    {
        $this->file($this->review, ['mailbox' => $this->mb, 'due' => '2026-11-30']);
        Digest::runScheduled();
        $this->assertSame([], $this->emails(SendAlertEmail::DIGEST));
        $p = $this->weekly()[0]->payload;
        $this->assertSame('Unassigned', $p['worst'][0]['owner'] === '' ? 'Unassigned' : $p['worst'][0]['owner']);
        $this->assertSame(1, $p['totals']['late']);
    }

    public function test_nothing_to_report_sends_no_summary()
    {
        $this->file($this->prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'stage_days' => 1]);
        $stats = Digest::runScheduled();
        $this->assertSame([], $this->weekly());
        $this->assertSame(1, $stats['skipped']['weekly_nothing']);
    }

    public function test_summary_is_sent_once_even_if_the_run_repeats()
    {
        $this->seed();
        Digest::runScheduled();
        Digest::runScheduled();
        $this->assertSame([$this->boss->id], $this->emailedIds(SendAlertEmail::WEEKLY));
    }

    public function test_weekly_switch_off()
    {
        \Option::set('filealerts.weekly_enabled', '0');
        $this->seed();
        $stats = Digest::runScheduled();
        $this->assertSame([], $this->weekly());
        $this->assertContains('weekly_off', $stats['notes']);
    }

    public function test_weekly_option_forces_the_summary_on_another_day()
    {
        $this->seed();
        $this->clockAt('2026-12-09 07:30');
        \Artisan::call('filealerts:digest', ['--weekly' => true]);
        $this->assertSame([$this->boss->id], $this->emailedIds(SendAlertEmail::WEEKLY));
    }

    public function test_weekly_job_does_not_send_to_someone_no_longer_admin()
    {
        $this->seed();
        Digest::runScheduled();
        $this->boss->role = \App\User::ROLE_USER;
        $this->boss->save();
        $sent = $this->capture(function () {
            foreach ($this->weekly() as $job) {
                $job->handle();
            }
        });
        $this->assertSame([], $sent);
    }
}

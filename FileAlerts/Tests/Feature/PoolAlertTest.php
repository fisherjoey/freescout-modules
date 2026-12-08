<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Services\PoolAlerts;
use Modules\FileAlerts\Services\Settings;
use Modules\FileAlerts\Tests\TestCase;

/** Feature A: which stages and files cause a pool alert. */
class PoolAlertTest extends TestCase
{
    private $mb;
    private $ann;
    private $bo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->ann = $this->agent([$this->mb], 'Ann');
        $this->bo = $this->agent([$this->mb], 'Bo');
    }

    public function test_unassigned_file_in_a_pool_stage_alerts_everyone_who_can_take_it()
    {
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $ids = PoolAlerts::fileEntered($file, $prep, null);
        $this->assertContains($this->ann->id, $ids);
        $this->assertContains($this->bo->id, $ids);
        $this->assertContains($this->ann->id, $this->emailedIds(SendAlertEmail::POOL));
        $this->assertCount(1, $this->bellJobs($this->ann));
    }

    public function test_named_stage_sends_nothing()
    {
        $intake = $this->stage('Intake', 'named', ['owner' => $this->ann->id]);
        $file = $this->file($intake, ['mailbox' => $this->mb]);
        $this->assertSame([], PoolAlerts::fileEntered($file, $intake, null));
        $this->assertSame([], $this->emails());
        $this->assertSame([], $this->bellJobs());
    }

    public function test_round_robin_stage_with_an_owner_sends_nothing()
    {
        $rr = $this->stage('Engagement', 'round_robin', ['users' => [$this->ann, $this->bo]]);
        $file = $this->file($rr, ['mailbox' => $this->mb, 'owner' => $this->ann]);
        $this->assertSame([], PoolAlerts::fileEntered($file, $rr, null));
    }

    public function test_rotation_stage_that_left_the_file_unassigned_is_not_a_pool()
    {
        // Least loaded with nobody eligible leaves the file unassigned, but the stage is not a pool.
        $ll = $this->stage('Review', 'least_loaded', ['users' => [$this->ann]]);
        $file = $this->file($ll, ['mailbox' => $this->mb]);
        $this->assertSame([], PoolAlerts::fileEntered($file, $ll, null));
        $this->assertSame([], $this->emails());
    }

    public function test_pool_stage_with_an_owner_column_counts_as_named()
    {
        // Client files treats a "pool" row with an owner as named (rows from before modes existed).
        $legacy = $this->stage('Old', 'pool', ['owner' => $this->ann->id]);
        $file = $this->file($legacy, ['mailbox' => $this->mb]);
        $this->assertSame([], PoolAlerts::fileEntered($file, $legacy, null));
    }

    public function test_file_already_owned_sends_nothing()
    {
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb, 'owner' => $this->bo]);
        $this->assertSame([], PoolAlerts::fileEntered($file, $prep, null));
    }

    public function test_final_stage_and_closed_file_send_nothing()
    {
        $done = $this->stage('Complete', 'pool', ['final' => true]);
        $file = $this->file($done, ['mailbox' => $this->mb]);
        $this->assertSame([], PoolAlerts::fileEntered($file, $done, null));

        $prep = $this->stage('Prep', 'pool');
        $closed = $this->file($prep, ['mailbox' => $this->mb, 'closed' => true]);
        $this->assertSame([], PoolAlerts::fileEntered($closed, $prep, null));
        $this->assertSame([], $this->emails());
    }

    public function test_file_that_has_moved_on_sends_nothing()
    {
        $prep = $this->stage('Prep', 'pool');
        $review = $this->stage('Review', 'pool');
        $file = $this->file($review, ['mailbox' => $this->mb]);
        // The event says Prep, but the file is already in Review.
        $this->assertSame([], PoolAlerts::fileEntered($file, $prep, null));
    }

    public function test_master_switch_off_sends_nothing()
    {
        \Option::set('filealerts.pool_enabled', '0');
        $this->assertFalse(Settings::poolEnabled());
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([], PoolAlerts::fileEntered($file, $prep, null));
        $this->assertSame([], $this->bellJobs());
    }

    public function test_stage_changed_action_alerts_and_skips_the_actor()
    {
        $intake = $this->stage('Intake', 'named', ['owner' => $this->ann->id]);
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->fireStageChanged($file, $intake, $prep, $this->ann);
        $this->assertSame([$this->bo->id], $this->emailedIds());
        $this->assertSame([], $this->bellJobs($this->ann));
        $this->assertCount(1, $this->bellJobs($this->bo));
    }

    public function test_stage_changed_without_an_actor_uses_the_signed_in_user()
    {
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        \Auth::login($this->bo);
        $this->fireStageChanged($file, null, $prep, null);
        $this->assertSame([$this->ann->id], $this->emailedIds());
    }

    public function test_file_opened_action_alerts_for_a_pool_first_stage()
    {
        $first = $this->stage('Engagement requested', 'pool');
        $file = $this->file($first, ['mailbox' => $this->mb]);
        \Eventy::action('clientfiles.file_opened', $file, $first);
        $this->assertSame([$this->ann->id, $this->bo->id], $this->emailedIds());
    }

    public function test_hooks_never_throw_on_bad_input()
    {
        \Eventy::action('clientfiles.stage_changed', 999999, null, 123456, null);
        \Eventy::action('clientfiles.file_opened', null, null);
        $this->assertSame([], $this->emails());
    }

    public function test_alert_text_and_payload()
    {
        $prep = $this->stage('Prep', 'pool');
        $customer = \App\Customer::create('pat@example.test', ['first_name' => 'Pat', 'last_name' => 'Lee']);
        $file = $this->file($prep, ['mailbox' => $this->mb, 'customer' => $customer, 'label' => '2026 return']);
        PoolAlerts::fileEntered($file, $prep, $this->bo);
        $job = $this->emails(SendAlertEmail::POOL)[0];
        $this->assertSame('Pat Lee', $job->payload['client']);
        $this->assertSame('Prep', $job->payload['stage']);
        $this->assertSame('2026 return', $job->payload['label']);
        $this->assertStringContainsString('/conversation/', $job->payload['conversation_url']);
        $this->assertSame((int) $this->sender->id, $job->mailbox_id);
        $this->assertSame('emails', $job->queue);
        $bell = $this->bell($this->ann);
        $this->assertCount(1, $bell);
        $data = json_decode($bell[0]->data, true);
        $this->assertSame('pool', $data['data']['filealerts']['type']);
        $this->assertSame('Pat Lee', $data['data']['filealerts']['client']);
    }

    public function test_file_without_conversations_emails_admins_only_and_has_no_bell()
    {
        $boss = $this->admin('Boss');
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep); // no conversations: admins only
        $ids = PoolAlerts::fileEntered($file, $prep, null);
        $this->assertSame([$boss->id], array_values(array_intersect($ids, [$boss->id, $this->ann->id, $this->bo->id])));
        $this->assertContains($boss->id, $this->emailedIds());
        $this->assertSame([], $this->bellJobs($boss));
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use Modules\FileAlerts\Services\PoolAlerts;
use Modules\FileAlerts\Tests\TestCase;

/** Feature A: who gets a pool alert. */
class RecipientsTest extends TestCase
{
    private $mb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
    }

    private function alerted($file, $stage, $actor = null)
    {
        $ids = PoolAlerts::fileEntered($file, $stage, $actor);
        sort($ids);
        return $ids;
    }

    public function test_stage_list_is_used_when_the_stage_has_one()
    {
        $ann = $this->agent([$this->mb], 'Ann');
        $bo = $this->agent([$this->mb], 'Bo');
        $cy = $this->agent([$this->mb], 'Cy');
        $prep = $this->stage('Prep', 'pool', ['users' => [$ann, $cy]]);
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([$ann->id, $cy->id], $this->alerted($file, $prep));
        $this->assertNotContains($bo->id, $this->emailedIds());
    }

    public function test_without_a_list_everyone_active_who_can_open_the_file_is_alerted()
    {
        $ann = $this->agent([$this->mb], 'Ann');
        $boss = $this->admin('Boss');
        $outsider = $this->agent([$this->makeMailbox()], 'Out');
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $ids = $this->alerted($file, $prep);
        $this->assertContains($ann->id, $ids);
        $this->assertContains($boss->id, $ids, 'admins can open every file');
        $this->assertNotContains($outsider->id, $ids, 'no access to the mailbox');
    }

    public function test_someone_who_cannot_open_every_conversation_is_left_out()
    {
        $other = $this->makeMailbox();
        $ann = $this->agent([$this->mb], 'Ann');
        $both = $this->agent([$this->mb, $other], 'Both');
        $prep = $this->stage('Prep', 'pool');
        $customer = $this->makeCustomer();
        $file = $this->file($prep, ['customer' => $customer, 'convs' => [$this->conv($this->mb, $customer), $this->conv($other, $customer)]]);
        $ids = $this->alerted($file, $prep);
        $this->assertContains($both->id, $ids);
        $this->assertNotContains($ann->id, $ids);
        $this->assertNotContains($ann->id, $this->emailedIds());
        $this->assertSame([], $this->bellJobs($ann));
    }

    public function test_listed_user_who_cannot_open_the_file_is_left_out()
    {
        $ann = $this->agent([$this->mb], 'Ann');
        $stranger = $this->agent([$this->makeMailbox()], 'Stranger');
        $prep = $this->stage('Prep', 'pool', ['users' => [$ann, $stranger]]);
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([$ann->id], $this->alerted($file, $prep));
    }

    public function test_see_only_assigned_user_is_left_out_unless_the_conversations_are_theirs()
    {
        $limited = $this->restricted([$this->mb], 'Lim');
        $prep = $this->stage('Prep', 'pool', ['users' => [$limited]]);
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([], $this->alerted($file, $prep));

        $customer = $this->makeCustomer();
        $mine = $this->file($prep, ['customer' => $customer, 'convs' => [$this->conv($this->mb, $customer, ['user_id' => $limited->id])]]);
        $this->assertSame([$limited->id], $this->alerted($mine, $prep));
    }

    public function test_the_actor_is_never_alerted()
    {
        $ann = $this->agent([$this->mb], 'Ann');
        $bo = $this->agent([$this->mb], 'Bo');
        $prep = $this->stage('Prep', 'pool', ['users' => [$ann, $bo]]);
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([$bo->id], $this->alerted($file, $prep, $ann));
        $this->assertSame([$bo->id], $this->emailedIds());
        $this->assertSame([], $this->bellJobs($ann));
    }

    public function test_actor_given_as_an_id_is_also_skipped()
    {
        $ann = $this->agent([$this->mb], 'Ann');
        $bo = $this->agent([$this->mb], 'Bo');
        $prep = $this->stage('Prep', 'pool', ['users' => [$ann, $bo]]);
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([$ann->id], $this->alerted($file, $prep, $bo->id));
    }

    public function test_disabled_users_are_not_alerted()
    {
        $ann = $this->agent([$this->mb], 'Ann');
        $gone = $this->agent([$this->mb], 'Gone');
        $gone->status = \App\User::STATUS_DISABLED;
        $gone->save();
        $prep = $this->stage('Prep', 'pool', ['users' => [$ann, $gone]]);
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([$ann->id], $this->alerted($file, $prep));
    }

    public function test_away_users_are_still_alerted()
    {
        // Someone who is not signed in and has not been seen for weeks still gets the alert.
        $away = $this->agent([$this->mb], 'Away');
        \DB::table('users')->where('id', $away->id)->update(['updated_at' => now()->subWeeks(6)]);
        $prep = $this->stage('Prep', 'pool', ['users' => [$away]]);
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([$away->id], $this->alerted($file, $prep));
        $this->assertSame([$away->id], $this->emailedIds());
    }

    public function test_no_recipients_means_nothing_is_queued()
    {
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([], $this->alerted($file, $prep));
        $this->assertSame([], $this->emails());
        $this->assertSame(0, \DB::table('fa_pool_alerts')->count());
    }
}

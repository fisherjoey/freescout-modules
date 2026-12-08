<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Tests\Feature;

use App\Subscription;
use Modules\FileAlerts\Jobs\SendAlertEmail;
use Modules\FileAlerts\Services\Digest;
use Modules\FileAlerts\Services\Notifier;
use Modules\FileAlerts\Services\PoolAlerts;
use Modules\FileAlerts\Tests\TestCase;

/** Email opt-outs (Notifications page) and the checks a queued email makes when it runs. */
class OptOutTest extends TestCase
{
    private $mb;
    private $ann;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->ann = $this->withEmails($this->agent([$this->mb], 'Ann'));
    }

    public function test_new_users_get_both_alert_emails_by_default()
    {
        $this->assertContains(Notifier::EVENT_POOL, Subscription::$default_subscriptions[Subscription::MEDIUM_EMAIL]);
        $this->assertContains(Notifier::EVENT_DIGEST, Subscription::$default_subscriptions[Subscription::MEDIUM_EMAIL]);
        $fresh = $this->makeUser(false, 'Fresh');
        $this->assertTrue(Notifier::wantsEmail($fresh, Notifier::EVENT_POOL));
        $this->assertTrue(Notifier::wantsEmail($fresh, Notifier::EVENT_DIGEST));
    }

    public function test_pool_opt_out_keeps_the_bell_and_drops_the_email()
    {
        $this->unsubscribe($this->ann, Notifier::EVENT_POOL);
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->assertSame([$this->ann->id], PoolAlerts::fileEntered($file, $prep));
        $this->assertSame([], $this->emails());
        $this->assertCount(1, $this->bell($this->ann));
    }

    public function test_digest_opt_out_keeps_the_bell_and_drops_the_email()
    {
        $this->unsubscribe($this->ann, Notifier::EVENT_DIGEST);
        $prep = $this->stage('Prep', 'pool');
        $this->file($prep, ['mailbox' => $this->mb, 'owner' => $this->ann, 'due' => '2026-12-01']);
        $stats = Digest::runScheduled();
        $this->assertSame([], $this->emails());
        $this->assertSame(1, $stats['daily_bell_only']);
        $this->assertCount(1, $this->bell($this->ann));
    }

    public function test_the_two_opt_outs_are_separate()
    {
        $this->unsubscribe($this->ann, Notifier::EVENT_DIGEST);
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $prep);
        $this->assertSame([$this->ann->id], $this->emailedIds(SendAlertEmail::POOL));
    }

    public function test_queued_pool_email_checks_the_opt_out_again_when_it_runs()
    {
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $prep);
        $this->unsubscribe($this->ann, Notifier::EVENT_POOL);
        $this->assertSame([], $this->deliverEmails());
    }

    public function test_held_email_is_dropped_when_the_file_was_taken_meanwhile()
    {
        $bo = $this->agent([$this->mb], 'Bo');
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        $this->clockAt('2026-12-08 23:00');
        PoolAlerts::fileEntered($file, $prep);
        \DB::table('cf_files')->where('id', $file->id)->update(['owner_user_id' => $bo->id]);
        $this->assertSame([], $this->deliverEmails());
    }

    public function test_held_email_is_dropped_when_the_file_moved_or_the_person_was_disabled()
    {
        $prep = $this->stage('Prep', 'pool');
        $review = $this->stage('Review', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $prep);
        \DB::table('cf_files')->where('id', $file->id)->update(['stage_id' => $review->id]);
        $this->assertSame([], $this->deliverEmails());

        \DB::table('cf_files')->where('id', $file->id)->update(['stage_id' => $prep->id]);
        $this->ann->status = \App\User::STATUS_DISABLED;
        $this->ann->save();
        $this->assertSame([], $this->deliverEmails());
    }

    public function test_held_email_still_goes_when_nothing_changed()
    {
        $prep = $this->stage('Prep', 'pool');
        $file = $this->file($prep, ['mailbox' => $this->mb]);
        PoolAlerts::fileEntered($file, $prep);
        $sent = $this->deliverEmails();
        $this->assertCount(1, $sent);
        $this->assertArrayHasKey($this->ann->email, $sent[0]->getTo());
    }

    public function test_notifications_page_rows_show_the_current_choices()
    {
        $this->unsubscribe($this->ann, Notifier::EVENT_DIGEST);
        $subs = Subscription::where('user_id', $this->ann->id)->get();
        $html = view('filealerts::partials.subscription_rows', [
            'person' => null, 'subscriptions' => $subs, 'mobile_available' => false, 'subscriptions_formname' => 'subscriptions',
        ])->render();
        $this->assertStringContainsString('A file I can take lands in a pool stage', $html);
        $this->assertStringContainsString('My daily list of late, due soon and stuck files', $html);
        $this->assertMatchesRegularExpression('/checked="checked" name="subscriptions\[1\]\[\]" value="150"/', $html);
        $this->assertDoesNotMatchRegularExpression('/checked="checked" name="subscriptions\[1\]\[\]" value="151"/', $html);
        $this->assertStringContainsString('value="151"', $html);
    }

    public function test_rows_name_the_person_escaped_when_an_admin_edits_someone_else()
    {
        $html = view('filealerts::partials.subscription_rows', [
            'person' => '<b>Eve</b>', 'subscriptions' => collect(), 'mobile_available' => false, 'subscriptions_formname' => 'subscriptions',
        ])->render();
        $this->assertStringContainsString('&lt;b&gt;Eve&lt;/b&gt; can take a file', $html);
        $this->assertStringNotContainsString('<b>Eve</b>', $html);
    }

    public function test_rows_appear_on_core_notifications_table()
    {
        $subs = Subscription::where('user_id', $this->ann->id)->get();
        ob_start();
        \Eventy::action('notifications_table.general.append', ['person' => null, 'subscriptions' => $subs, 'mobile_available' => false, 'subscriptions_formname' => 'subscriptions']);
        $html = ob_get_clean();
        $this->assertStringContainsString('fa-subs', $html);
    }
}

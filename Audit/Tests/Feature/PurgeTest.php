<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Tests\Feature;

use Modules\Audit\Entities\Purge;
use Modules\Audit\Services\Clock;
use Modules\Audit\Services\PurgeRefused;
use Modules\Audit\Services\Retention;
use Modules\Audit\Tests\TestCase;

class PurgeTest extends TestCase
{
    private $mb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->setYears(5);
    }

    private function old($closedAt = '2019-01-01 00:00:00')
    {
        $id = $this->conv($this->mb, ['closed_at' => $closedAt]);
        $this->thread($id);
        return $id;
    }

    private function exists($id)
    {
        return \DB::table('conversations')->where('id', $id)->exists();
    }

    private function run_($phrase = null, $count = null, $fingerprint = null)
    {
        $plan = Retention::plan();
        return Retention::purge(
            $this->admin(),
            $phrase ?? 'PURGE ' . $plan['count'],
            $count ?? (string) $plan['count'],
            $fingerprint ?? $plan['fingerprint']
        );
    }

    private function assertRefused(callable $fn, $needle)
    {
        try {
            $fn();
        } catch (PurgeRefused $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
            return;
        }
        $this->fail('Purge was not refused');
    }

    public function test_exact_phrase_purges_eligible_conversations_and_their_threads()
    {
        $a = $this->old();
        $b = $this->old();
        $open = $this->conv($this->mb, []);
        $recent = $this->conv($this->mb, ['closed_at' => '2025-01-01 00:00:00']);

        $summary = $this->run_();

        $this->assertFalse($this->exists($a));
        $this->assertFalse($this->exists($b));
        $this->assertTrue($this->exists($open));
        $this->assertTrue($this->exists($recent));
        $this->assertSame(0, \DB::table('threads')->whereIn('conversation_id', [$a, $b])->count());
        $this->assertSame(0, \DB::table('conversation_folder')->whereIn('conversation_id', [$a, $b])->count());
        $this->assertSame(2, (int) $summary->purged_count);
    }

    /** @dataProvider wrongPhrases */
    public function test_anything_but_the_exact_phrase_deletes_nothing($phrase)
    {
        $a = $this->old();
        $this->assertRefused(function () use ($phrase) {
            $plan = Retention::plan();
            Retention::purge($this->admin(), $phrase, (string) $plan['count'], $plan['fingerprint']);
        }, 'phrase');
        $this->assertTrue($this->exists($a));
        $this->assertSame(0, Purge::count());
    }

    public function wrongPhrases()
    {
        return [
            'empty' => [''],
            'lower case' => ['purge 1'],
            'wrong number' => ['PURGE 2'],
            'trailing space' => ['PURGE 1 '],
            'no space' => ['PURGE1'],
            'just yes' => ['yes'],
        ];
    }

    public function test_missing_phrase_or_count_is_refused()
    {
        $a = $this->old();
        $plan = Retention::plan();
        $this->assertRefused(function () use ($plan) {
            Retention::purge($this->admin(), null, '1', $plan['fingerprint']);
        }, 'incomplete');
        $this->assertRefused(function () use ($plan) {
            Retention::purge($this->admin(), 'PURGE 1', null, $plan['fingerprint']);
        }, 'incomplete');
        $this->assertRefused(function () use ($plan) {
            Retention::purge($this->admin(), 'PURGE 1', '1.0', $plan['fingerprint']);
        }, 'incomplete');
        $this->assertTrue($this->exists($a));
    }

    public function test_count_change_between_dry_run_and_confirm_aborts()
    {
        $a = $this->old();
        $plan = Retention::plan();
        $this->assertSame(1, $plan['count']);

        // Another conversation becomes eligible after the admin saw the count.
        $b = $this->old();

        $this->assertRefused(function () use ($plan) {
            Retention::purge($this->admin(), 'PURGE 1', '1', $plan['fingerprint']);
        }, 'changed');
        $this->assertTrue($this->exists($a));
        $this->assertTrue($this->exists($b));
        $this->assertSame(0, Purge::count());
    }

    public function test_same_count_but_different_conversations_aborts()
    {
        $a = $this->old();
        $plan = Retention::plan();
        // $a is reopened and a different one becomes eligible: count still 1.
        \DB::table('conversations')->where('id', $a)->update(['status' => \App\Conversation::STATUS_ACTIVE]);
        $b = $this->old();
        $this->assertSame(1, Retention::plan()['count']);

        $this->assertRefused(function () use ($plan) {
            Retention::purge($this->admin(), 'PURGE 1', '1', $plan['fingerprint']);
        }, 'changed');
        $this->assertTrue($this->exists($b));
    }

    public function test_nothing_happens_when_retention_is_off()
    {
        $a = $this->old();
        $plan = Retention::plan();
        $this->setYears(null);
        $this->assertRefused(function () use ($plan) {
            Retention::purge($this->admin(), 'PURGE 1', '1', $plan['fingerprint']);
        }, 'No retention period');
        $this->assertTrue($this->exists($a));
    }

    public function test_zero_count_is_refused()
    {
        $this->assertRefused(function () {
            Retention::purge($this->admin(), 'PURGE 0', '0', Retention::fingerprint([]));
        }, 'nothing to purge');
    }

    public function test_one_run_deletes_at_most_the_cap_oldest_first()
    {
        config(['audit.purge_cap' => 3]);
        $ids = [];
        foreach (['2019-05-01', '2019-01-01', '2019-04-01', '2019-02-01', '2019-03-01'] as $d) {
            $ids[$d] = $this->old($d . ' 00:00:00');
        }
        $plan = Retention::plan();
        $this->assertSame(3, $plan['count']);

        $summary = $this->run_();

        $this->assertSame(3, (int) $summary->purged_count);
        $this->assertFalse($this->exists($ids['2019-01-01']));
        $this->assertFalse($this->exists($ids['2019-02-01']));
        $this->assertFalse($this->exists($ids['2019-03-01']));
        $this->assertTrue($this->exists($ids['2019-04-01']));
        $this->assertTrue($this->exists($ids['2019-05-01']));
        $this->assertSame(2, Retention::count());
    }

    public function test_work_is_handed_to_core_in_batches_and_other_modules_are_told()
    {
        config(['audit.purge_batch' => 2]);
        $ids = [$this->old('2019-01-01 00:00:00'), $this->old('2019-01-02 00:00:00'), $this->old('2019-01-03 00:00:00'), $this->old('2019-01-04 00:00:00'), $this->old('2019-01-05 00:00:00')];

        $seen = [];
        $listener = function ($conversation_ids) use (&$seen) {
            // Rows must still exist when other modules are told, so they can clean up.
            $seen[] = [array_values($conversation_ids), \DB::table('conversations')->whereIn('id', $conversation_ids)->count()];
        };
        \Eventy::addAction('conversations.before_delete_forever', $listener, 30, 1);
        try {
            $this->run_();
        } finally {
            \Eventy::removeAction('conversations.before_delete_forever', $listener, 30);
        }

        $this->assertSame([[array_slice($ids, 0, 2), 2], [array_slice($ids, 2, 2), 2], [array_slice($ids, 4, 1), 1]], $seen);
    }

    public function test_modules_listening_to_core_hook_clean_their_rows()
    {
        if (!\Schema::hasTable('tg_conversation_tag')) {
            $this->markTestSkipped('Tags module tables not present');
        }
        $a = $this->old();
        $tag = \DB::table('tg_tags')->insertGetId(['name' => 'audit-test-' . uniqid(), 'created_at' => self::NOW, 'updated_at' => self::NOW]);
        \DB::table('tg_conversation_tag')->insert(['conversation_id' => $a, 'tag_id' => $tag]);

        $this->run_();

        $this->assertSame(0, \DB::table('tg_conversation_tag')->where('conversation_id', $a)->count());
    }

    public function test_attachments_are_removed_from_database_and_disk()
    {
        $a = $this->old();
        $threadId = \DB::table('threads')->where('conversation_id', $a)->value('id');
        $att = \App\Attachment::create('t4-slip.txt', 'text/plain', \App\Attachment::TYPE_TEXT, 'client data', null, false, $threadId);
        $this->assertNotFalse($att);
        $this->assertTrue($att->fileExists());
        $path = $att->getStorageFilePath();

        $this->run_();

        $this->assertSame(0, \App\Attachment::where('id', $att->id)->count());
        $this->assertFalse(\App\Attachment::getDisk()->exists($path));
    }

    public function test_followers_are_removed()
    {
        $a = $this->old();
        $u = $this->agent();
        \DB::table('followers')->insert(['conversation_id' => $a, 'user_id' => $u->id]);
        $this->run_();
        $this->assertSame(0, \DB::table('followers')->where('conversation_id', $a)->count());
    }

    public function test_summary_row_records_who_when_how_many_and_years()
    {
        $this->old();
        $this->old();
        $admin = $this->admin('Robin');
        $plan = Retention::plan();
        Retention::purge($admin, 'PURGE 2', '2', $plan['fingerprint'], '192.0.2.9');

        $p = Purge::firstOrFail();
        $this->assertSame((int) $admin->id, (int) $p->user_id);
        $this->assertSame('Robin Test', $p->user_name);
        $this->assertSame(5, (int) $p->years);
        $this->assertSame('2021-06-15 12:00:00', $p->cutoff_at->format('Y-m-d H:i:s'));
        $this->assertSame(2, (int) $p->requested_count);
        $this->assertSame(2, (int) $p->purged_count);
        $this->assertSame('done', $p->outcome);
        $this->assertSame('192.0.2.9', $p->ip);
        $this->assertSame(self::NOW, $p->created_at->format('Y-m-d H:i:s'));
    }

    public function test_summary_rows_are_append_only()
    {
        $this->old();
        $p = $this->run_();
        try {
            $p->purged_count = 0;
            $p->save();
            $this->fail('update allowed');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
        try {
            $p->delete();
            $this->fail('delete allowed');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
        $this->assertSame(1, (int) Purge::find($p->id)->purged_count);
    }

    public function test_each_run_appends_a_new_row()
    {
        config(['audit.purge_cap' => 1]);
        $this->old('2019-01-01 00:00:00');
        $this->old('2019-01-02 00:00:00');
        $this->run_();
        $this->run_();
        $this->assertSame([1, 1], Purge::orderBy('id')->pluck('purged_count')->map(function ($n) {
            return (int) $n;
        })->all());
        $this->assertSame(0, Retention::count());
    }

    public function test_nothing_purges_by_itself()
    {
        $a = $this->old();
        // The only scheduled command is the access log prune; run it and the scheduler entry.
        \Artisan::call('audit:prune');
        $this->assertTrue($this->exists($a));
        $commands = [];
        foreach (app(\Illuminate\Console\Scheduling\Schedule::class)->events() as $e) {
            $commands[] = $e->command;
        }
        $mine = array_values(array_filter($commands, function ($c) {
            return strpos((string) $c, 'audit:') !== false;
        }));
        $this->assertCount(1, $mine);
        $this->assertStringContainsString('audit:prune', $mine[0]);
    }
}

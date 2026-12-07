<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Tests\Feature;

use App\Conversation;
use App\Thread;
use Modules\Audit\Entities\AccessLog;
use Modules\Audit\Entities\Purge;
use Modules\Audit\Services\Retention;
use Modules\Audit\Tests\TestCase;

/**
 * What happens while a purge is running: conversations that stop being
 * eligible part way through, the record written before deleting, and runs
 * that stop on an error. "Now" is 2026-06-15 12:00:00 UTC, five years.
 */
class PurgeSafetyTest extends TestCase
{
    private $mb;
    private $listeners = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->setYears(5);
    }

    protected function tearDown(): void
    {
        foreach ($this->listeners as $l) {
            \Eventy::removeAction('conversations.before_delete_forever', $l, 30);
        }
        $this->listeners = [];
        parent::tearDown();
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

    /** Call $fn($batchNumber, $ids) when core is told about each batch, before it deletes. */
    private function onCoreBatch(callable $fn)
    {
        $n = 0;
        $l = function ($ids) use (&$n, $fn) {
            $fn(++$n, array_values($ids));
        };
        \Eventy::addAction('conversations.before_delete_forever', $l, 30, 1);
        $this->listeners[] = $l;
    }

    private function run_($user = null, $removeLog = false)
    {
        $plan = Retention::plan();
        return Retention::purge($user ?: $this->admin(), 'PURGE ' . $plan['count'], (string) $plan['count'], $plan['fingerprint'], null, $removeLog);
    }

    private function row()
    {
        return \DB::table('audit_purges')->orderBy('id', 'desc')->first();
    }

    // M2: re-check each batch.

    public function test_conversation_reopened_by_a_client_reply_mid_run_is_kept()
    {
        config(['audit.purge_batch' => 1]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $c = $this->old('2019-01-03 00:00:00');

        // While batch 1 is being deleted, the client writes in about $c:
        // core reopens it and adds the reply. closed_at is left as it was.
        $this->onCoreBatch(function ($n) use ($c) {
            if ($n === 1) {
                \DB::table('conversations')->where('id', $c)->update(['status' => Conversation::STATUS_ACTIVE]);
                $this->thread($c, 'new reply', '2026-06-15 11:59:00');
            }
        });

        $summary = $this->run_();

        $this->assertFalse($this->exists($a));
        $this->assertFalse($this->exists($b));
        $this->assertTrue($this->exists($c), 'reopened conversation was deleted');
        $this->assertSame(2, \DB::table('threads')->where('conversation_id', $c)->count());
        $this->assertSame(2, (int) $summary->purged_count);
        $this->assertSame(1, (int) $summary->skipped_count);
        $this->assertSame((string) $c, $summary->skipped_ids);
        $this->assertSame('done', $summary->outcome);
    }

    public function test_status_change_alone_is_enough_to_skip()
    {
        config(['audit.purge_batch' => 1]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $this->onCoreBatch(function ($n) use ($b) {
            if ($n === 1) {
                \DB::table('conversations')->where('id', $b)->update(['status' => Conversation::STATUS_PENDING]);
            }
        });
        $summary = $this->run_();
        $this->assertFalse($this->exists($a));
        $this->assertTrue($this->exists($b));
        $this->assertSame(1, (int) $summary->skipped_count);
    }

    public function test_new_thread_on_a_still_closed_conversation_mid_run_is_kept()
    {
        // A path that adds a thread and closes again without touching closed_at.
        config(['audit.purge_batch' => 1]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $this->onCoreBatch(function ($n) use ($b) {
            if ($n === 1) {
                $this->thread($b, 'note', '2026-06-01 00:00:00', Thread::TYPE_NOTE);
            }
        });
        $summary = $this->run_();
        $this->assertFalse($this->exists($a));
        $this->assertTrue($this->exists($b));
        $this->assertSame(1, (int) $summary->purged_count);
        $this->assertSame(1, (int) $summary->skipped_count);
    }

    public function test_client_file_reopened_mid_run_keeps_its_conversation()
    {
        config(['audit.purge_batch' => 1]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $file = $this->fileFor($b, '2019-02-01 00:00:00');
        $this->onCoreBatch(function ($n) use ($file) {
            if ($n === 1) {
                \DB::table('cf_files')->where('id', $file)->update(['closed_at' => null]);
            }
        });
        $summary = $this->run_();
        $this->assertFalse($this->exists($a));
        $this->assertTrue($this->exists($b));
        $this->assertSame(1, (int) $summary->skipped_count);
    }

    public function test_conversation_deleted_elsewhere_mid_run_is_counted_as_skipped()
    {
        config(['audit.purge_batch' => 1]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $this->onCoreBatch(function ($n) use ($b) {
            if ($n === 1) {
                \DB::table('conversations')->where('id', $b)->delete();
            }
        });
        $summary = $this->run_();
        $this->assertSame(1, (int) $summary->purged_count);
        $this->assertSame(1, (int) $summary->skipped_count);
        $this->assertSame('done', $summary->outcome);
    }

    public function test_batch_hook_runs_before_each_recheck_and_only_eligible_ids_reach_core()
    {
        config(['audit.purge_batch' => 2]);
        $ids = [$this->old('2019-01-01 00:00:00'), $this->old('2019-01-02 00:00:00'), $this->old('2019-01-03 00:00:00'), $this->old('2019-01-04 00:00:00')];
        $hookCalls = [];
        Retention::setBatchHook(function ($n, $batch) use (&$hookCalls, $ids) {
            $hookCalls[] = [$n, $batch];
            if ($n === 2) {
                // Reopen one of the two in this very batch, after the plan was fixed.
                \DB::table('conversations')->where('id', $ids[3])->update(['status' => Conversation::STATUS_ACTIVE]);
            }
        });
        $toCore = [];
        $this->onCoreBatch(function ($n, $batch) use (&$toCore) {
            $toCore[] = $batch;
        });

        $summary = $this->run_();

        $this->assertSame([[1, [$ids[0], $ids[1]]], [2, [$ids[2], $ids[3]]]], $hookCalls);
        $this->assertSame([[$ids[0], $ids[1]], [$ids[2]]], $toCore);
        $this->assertTrue($this->exists($ids[3]));
        $this->assertSame(3, (int) $summary->purged_count);
        $this->assertSame((string) $ids[3], $summary->skipped_ids);
    }

    public function test_a_batch_where_nothing_is_still_eligible_does_not_call_core()
    {
        config(['audit.purge_batch' => 1]);
        $a = $this->old();
        Retention::setBatchHook(function () use ($a) {
            \DB::table('conversations')->where('id', $a)->update(['status' => Conversation::STATUS_ACTIVE]);
        });
        $called = 0;
        $this->onCoreBatch(function () use (&$called) {
            $called++;
        });
        $summary = $this->run_();
        $this->assertSame(0, $called);
        $this->assertTrue($this->exists($a));
        $this->assertSame(0, (int) $summary->purged_count);
        $this->assertSame(1, (int) $summary->skipped_count);
    }

    public function test_skipped_conversations_are_reported_to_the_admin()
    {
        config(['audit.purge_batch' => 1]);
        $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $this->onCoreBatch(function ($n) use ($b) {
            \DB::table('conversations')->where('id', $b)->update(['status' => Conversation::STATUS_ACTIVE]);
        });
        $summary = $this->run_();
        $this->assertSame('Skipped 1: no longer eligible.', Retention::skippedText($summary));
    }

    // M4: the record comes first and tracks progress.

    public function test_record_is_written_before_anything_is_deleted()
    {
        $a = $this->old('2019-01-01 00:00:00');
        $this->old('2019-01-02 00:00:00');
        $plan = Retention::plan();
        $admin = $this->admin('Robin');
        $seen = null;
        $this->onCoreBatch(function ($n) use (&$seen, $a) {
            if ($n === 1) {
                $seen = [\DB::table('audit_purges')->count(), $this->row(), $this->exists($a)];
            }
        });

        Retention::purge($admin, 'PURGE 2', '2', $plan['fingerprint'], '192.0.2.9');

        $this->assertNotNull($seen, 'core was never called');
        [$count, $row, $stillThere] = $seen;
        $this->assertTrue($stillThere);
        $this->assertSame(1, $count, 'no purge record existed when deleting started');
        $this->assertSame('running', $row->outcome);
        $this->assertSame(2, (int) $row->requested_count);
        $this->assertSame(0, (int) $row->purged_count);
        $this->assertSame($plan['fingerprint'], $row->fingerprint);
        $this->assertSame((int) $admin->id, (int) $row->user_id);
        $this->assertSame('Robin Test', $row->user_name);
        $this->assertSame(5, (int) $row->years);
        $this->assertSame('192.0.2.9', $row->ip);
        $this->assertSame(self::NOW, $row->created_at);

        $final = $this->row();
        $this->assertSame('done', $final->outcome);
        $this->assertSame(2, (int) $final->purged_count);
        $this->assertSame(self::NOW, $final->finished_at);
        $this->assertSame(1, \DB::table('audit_purges')->count());
    }

    public function test_a_run_killed_mid_way_leaves_a_running_record_with_progress()
    {
        // The state of audit_purges at the moment core is told about batch 3
        // is exactly what a PHP timeout or fatal error at that point leaves.
        config(['audit.purge_batch' => 1]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $c = $this->old('2019-01-03 00:00:00');
        $atKill = null;
        $this->onCoreBatch(function ($n) use (&$atKill) {
            if ($n === 3) {
                $atKill = $this->row();
            }
        });
        $this->run_();

        $this->assertNotNull($atKill);
        $this->assertSame('running', $atKill->outcome);
        $this->assertSame(2, (int) $atKill->purged_count);
        $this->assertSame(3, (int) $atKill->requested_count);
        $this->assertNull($atKill->finished_at);
    }

    public function test_exception_mid_run_marks_the_record_failed_with_the_reason()
    {
        config(['audit.purge_batch' => 1]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $c = $this->old('2019-01-03 00:00:00');
        Retention::setBatchHook(function ($n) {
            if ($n === 2) {
                throw new \RuntimeException('storage went away');
            }
        });

        $summary = Retention::purge($this->admin(), 'PURGE 3', '3', Retention::fingerprint([$a, $b, $c]));

        $this->assertFalse($this->exists($a));
        $this->assertTrue($this->exists($b));
        $this->assertTrue($this->exists($c));
        $row = $this->row();
        $this->assertSame('failed', $row->outcome);
        $this->assertSame(1, (int) $row->purged_count);
        $this->assertStringContainsString('storage went away', $row->error);
        $this->assertSame(self::NOW, $row->finished_at);
        $this->assertSame('failed', $summary->outcome);
    }

    public function test_php_error_inside_cores_delete_rolls_back_that_batch_and_fails_the_record()
    {
        config(['audit.purge_batch' => 2]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $this->onCoreBatch(function () {
            throw new \TypeError('bad listener');
        });
        $summary = $this->run_();
        $this->assertTrue($this->exists($a));
        $this->assertTrue($this->exists($b));
        $this->assertSame('failed', $summary->outcome);
        $this->assertSame(0, (int) $summary->purged_count);
        $this->assertStringContainsString('bad listener', $summary->error);
    }

    public function test_shutdown_handler_closes_a_record_left_running()
    {
        $row = Purge::start(['user_name' => 'x', 'years' => 5, 'requested_count' => 3, 'purged_count' => 1, 'created_at' => self::NOW]);
        Retention::closeIfStillRunning($row->id);
        $r = $this->row();
        $this->assertSame('failed', $r->outcome);
        $this->assertStringContainsString('stopped before finishing', $r->error);
        $this->assertSame(1, (int) $r->purged_count);

        // A finished row is left alone.
        $done = Purge::start(['user_name' => 'x', 'years' => 5, 'requested_count' => 3, 'purged_count' => 0, 'created_at' => self::NOW]);
        Purge::progress($done->id, ['outcome' => 'done', 'purged_count' => 3]);
        Retention::closeIfStillRunning($done->id);
        $this->assertSame('done', $this->row()->outcome);
        $this->assertNull($this->row()->error);
    }

    public function test_web_protections_are_set_for_the_run()
    {
        $this->old();
        $prevAbort = ignore_user_abort(false);
        $prevLimit = ini_get('max_execution_time');
        set_time_limit(30);
        try {
            $this->run_();
            $this->assertSame(1, ignore_user_abort());
            $this->assertGreaterThanOrEqual((int) config('audit.purge_time_limit'), (int) ini_get('max_execution_time'));
        } finally {
            ignore_user_abort((bool) $prevAbort);
            set_time_limit((int) $prevLimit);
        }
    }

    public function test_an_unlimited_time_limit_is_not_lowered()
    {
        $this->old();
        $prev = ini_get('max_execution_time');
        set_time_limit(0);
        try {
            $this->run_();
            $this->assertSame('0', ini_get('max_execution_time'));
        } finally {
            set_time_limit((int) $prev);
        }
    }

    public function test_the_cap_still_holds()
    {
        config(['audit.purge_cap' => 2, 'audit.purge_batch' => 1]);
        $ids = [$this->old('2019-01-01 00:00:00'), $this->old('2019-01-02 00:00:00'), $this->old('2019-01-03 00:00:00')];
        $summary = $this->run_();
        $this->assertSame(2, (int) $summary->purged_count);
        $this->assertTrue($this->exists($ids[2]));
    }

    public function test_stale_running_row_is_shown_as_interrupted()
    {
        $old = Purge::start(['user_name' => 'Crashed', 'years' => 5, 'requested_count' => 9, 'purged_count' => 4, 'created_at' => '2026-06-15 10:00:00', 'updated_at' => '2026-06-15 10:05:00']);
        $fresh = Purge::start(['user_name' => 'Busy', 'years' => 5, 'requested_count' => 9, 'purged_count' => 1, 'created_at' => '2026-06-15 11:58:00', 'updated_at' => '2026-06-15 11:59:00']);
        $this->assertSame('interrupted', Purge::find($old->id)->displayOutcome());
        $this->assertSame('running', Purge::find($fresh->id)->displayOutcome());
    }

    // Append-only: only progress() on a running row may change anything.

    public function test_purge_rows_cannot_be_changed_or_removed_through_the_model()
    {
        $this->old();
        $p = $this->run_();
        $id = $p->id;
        $before = (array) $this->row();

        $attempts = [
            'save' => function () use ($id) {
                $m = Purge::find($id);
                $m->purged_count = 0;
                $m->save();
            },
            'instance delete' => function () use ($id) {
                Purge::find($id)->delete();
            },
            'destroy' => function () use ($id) {
                Purge::destroy($id);
            },
            'mass update' => function () use ($id) {
                Purge::where('id', $id)->update(['purged_count' => 0]);
            },
            'mass delete' => function () use ($id) {
                Purge::where('id', $id)->delete();
            },
            'increment' => function () use ($id) {
                Purge::where('id', $id)->increment('purged_count');
            },
            'instance decrement' => function () use ($id) {
                Purge::find($id)->decrement('purged_count');
            },
            'truncate' => function () {
                Purge::truncate();
            },
            'force delete' => function () use ($id) {
                Purge::where('id', $id)->forceDelete();
            },
        ];
        foreach ($attempts as $name => $fn) {
            try {
                $fn();
                $this->fail($name . ' was allowed');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage(), $name);
            }
        }
        $this->assertEquals($before, (array) $this->row());
    }

    public function test_progress_refuses_finished_rows()
    {
        $this->old();
        $p = $this->run_();
        $before = (array) $this->row();
        $this->assertFalse(Purge::progress($p->id, ['purged_count' => 0, 'outcome' => 'running']));
        $this->assertFalse(Purge::progress($p->id, ['outcome' => 'failed', 'error' => 'rewritten']));
        $this->assertEquals($before, (array) $this->row());
    }

    /** @dataProvider fixedColumns */
    public function test_progress_refuses_the_columns_that_say_who_when_and_what($column, $value)
    {
        $row = Purge::start(['user_id' => 1, 'user_name' => 'Robin', 'years' => 5, 'cutoff_at' => '2021-06-15 12:00:00', 'requested_count' => 3, 'purged_count' => 0, 'fingerprint' => str_repeat('a', 64), 'ip' => '192.0.2.1', 'created_at' => self::NOW]);
        $before = (array) $this->row();
        try {
            Purge::progress($row->id, ['purged_count' => 1, $column => $value]);
            $this->fail($column . ' was changed');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
        $this->assertEquals($before, (array) $this->row());
    }

    public function fixedColumns()
    {
        return [
            ['id', 999999],
            ['user_id', 2],
            ['user_name', 'Someone else'],
            ['years', 1],
            ['cutoff_at', '2025-01-01 00:00:00'],
            ['requested_count', 500],
            ['fingerprint', str_repeat('b', 64)],
            ['ip', '198.51.100.1'],
            ['created_at', '2020-01-01 00:00:00'],
        ];
    }

    public function test_progress_refuses_an_unknown_outcome()
    {
        $row = Purge::start(['user_name' => 'x', 'years' => 5, 'requested_count' => 1, 'purged_count' => 0, 'created_at' => self::NOW]);
        try {
            Purge::progress($row->id, ['outcome' => 'partial']);
            $this->fail('unknown outcome accepted');
        } catch (\LogicException $e) {
            $this->assertSame('running', $this->row()->outcome);
        }
    }

    public function test_progress_updates_a_running_row()
    {
        $row = Purge::start(['user_name' => 'x', 'years' => 5, 'requested_count' => 3, 'purged_count' => 0, 'created_at' => self::NOW]);
        $this->assertTrue(Purge::progress($row->id, ['purged_count' => 2, 'skipped_count' => 1]));
        $r = $this->row();
        $this->assertSame(2, (int) $r->purged_count);
        $this->assertSame(1, (int) $r->skipped_count);
        $this->assertSame('running', $r->outcome);
        $this->assertSame(self::NOW, $r->updated_at);
    }

    // L1: the newest thread must also be past the cutoff.

    /** @dataProvider threadTypes */
    public function test_a_recent_thread_of_any_kind_keeps_an_old_closed_conversation($type)
    {
        $c = $this->old('2019-01-01 00:00:00');
        $this->assertSame([$c], Retention::eligibleIds(100));
        $this->thread($c, 'later', '2024-03-01 00:00:00', $type);
        $this->assertSame([], Retention::eligibleIds(100));
        $this->assertSame(0, Retention::count());
        $this->assertSame([], Retention::byMailbox());
        $this->assertSame([], Retention::csvRows());
    }

    public function threadTypes()
    {
        return [
            'customer message' => [Thread::TYPE_CUSTOMER],
            'user reply' => [Thread::TYPE_MESSAGE],
            'note' => [Thread::TYPE_NOTE],
            'line item' => [Thread::TYPE_LINEITEM],
            'chat' => [Thread::TYPE_CHAT],
        ];
    }

    public function test_newest_thread_boundary_is_strict()
    {
        // Cutoff is 2021-06-15 12:00:00.
        $exact = $this->old('2019-01-01 00:00:00');
        $this->thread($exact, 'x', '2021-06-15 12:00:00');
        $before = $this->old('2019-01-01 00:00:00');
        $this->thread($before, 'x', '2021-06-15 11:59:59');
        $after = $this->old('2019-01-01 00:00:00');
        $this->thread($after, 'x', '2021-06-15 12:00:01');
        $this->assertSame([$before], Retention::eligibleIds(100));
    }

    public function test_reclosed_without_closed_at_update_is_not_eligible()
    {
        // Closed in 2019, reopened in 2025 by a reply, closed again through a
        // path that does not update closed_at.
        $c = $this->old('2019-01-01 00:00:00');
        $this->thread($c, 'reply', '2025-05-01 00:00:00', Thread::TYPE_CUSTOMER);
        $this->thread($c, 'answer', '2025-05-02 00:00:00', Thread::TYPE_MESSAGE);
        $this->assertSame(Conversation::STATUS_CLOSED, (int) \DB::table('conversations')->where('id', $c)->value('status'));
        $this->assertSame([], Retention::eligibleIds(100));
        $this->assertSame(0, Retention::plan()['count']);
    }

    public function test_thread_without_a_date_keeps_the_conversation()
    {
        $c = $this->old('2019-01-01 00:00:00');
        $t = $this->thread($c, 'x', '2019-01-01 00:00:00');
        \DB::table('threads')->where('id', $t)->update(['created_at' => null]);
        $this->assertSame([], Retention::eligibleIds(100));
    }

    public function test_threads_of_other_conversations_do_not_matter()
    {
        $c = $this->old('2019-01-01 00:00:00');
        $other = $this->conv($this->mb, []);
        $this->thread($other, 'x', '2026-06-01 00:00:00');
        $this->assertSame([$c], Retention::eligibleIds(100));
    }

    // L7: optional removal of the module's own access log rows.

    private function viewRow($convId, $email = 'client@example.test')
    {
        return AccessLog::create(['action' => 'view', 'user_id' => 1, 'user_name' => 'U', 'conversation_id' => $convId, 'conversation_number' => $convId, 'customer_email' => $email, 'created_at' => self::NOW, 'last_seen_at' => self::NOW])->id;
    }

    public function test_access_log_rows_are_kept_by_default()
    {
        $a = $this->old();
        $this->viewRow($a);
        $summary = $this->run_();
        $this->assertFalse($this->exists($a));
        $this->assertSame(1, AccessLog::where('conversation_id', $a)->count());
        $this->assertNull($summary->log_rows_removed);
    }

    public function test_access_log_rows_of_purged_conversations_can_be_removed()
    {
        config(['audit.purge_batch' => 1]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $kept = $this->conv($this->mb, []);
        $this->viewRow($a);
        $this->viewRow($a);
        $this->viewRow($b);
        $otherView = $this->viewRow($kept);
        $export = AccessLog::create(['action' => 'export', 'user_name' => 'U', 'detail' => 'x', 'created_at' => self::NOW, 'last_seen_at' => self::NOW])->id;
        // $b is reopened mid-run, so it and its log rows stay.
        $this->onCoreBatch(function ($n) use ($b) {
            \DB::table('conversations')->where('id', $b)->update(['status' => Conversation::STATUS_ACTIVE]);
        });

        $summary = $this->run_(null, true);

        $this->assertSame(0, AccessLog::where('conversation_id', $a)->count());
        $this->assertSame(1, AccessLog::where('conversation_id', $b)->count());
        $this->assertTrue(AccessLog::where('id', $otherView)->exists());
        $this->assertTrue(AccessLog::where('id', $export)->exists());
        $this->assertSame(2, (int) $summary->log_rows_removed);
    }

    public function test_access_log_removal_spares_a_skipped_conversation_in_the_same_batch()
    {
        config(['audit.purge_batch' => 2]);
        $a = $this->old('2019-01-01 00:00:00');
        $b = $this->old('2019-01-02 00:00:00');
        $this->viewRow($a);
        $this->viewRow($b);
        Retention::setBatchHook(function () use ($b) {
            \DB::table('conversations')->where('id', $b)->update(['status' => Conversation::STATUS_ACTIVE]);
        });

        $summary = $this->run_(null, true);

        $this->assertFalse($this->exists($a));
        $this->assertTrue($this->exists($b));
        $this->assertSame(0, AccessLog::where('conversation_id', $a)->count());
        $this->assertSame(1, AccessLog::where('conversation_id', $b)->count());
        $this->assertSame(1, (int) $summary->log_rows_removed);
    }
}

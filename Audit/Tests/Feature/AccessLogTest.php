<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Tests\Feature;

use Modules\Audit\Entities\AccessLog;
use Modules\Audit\Entities\Purge;
use Modules\Audit\Services\AccessLogger;
use Modules\Audit\Services\Clock;
use Modules\Audit\Services\Settings;
use Modules\Audit\Tests\TestCase;

class AccessLogTest extends TestCase
{
    private function conversation()
    {
        return $this->incoming($this->makeMailbox(), $this->makeCustomer(), 'Secret T4 details');
    }

    public function test_view_hook_records_ids_names_and_customer_email_but_no_content()
    {
        $c = $this->conversation();
        $u = $this->agent('Dana');
        \Auth::login($u);

        \Eventy::action('conversation.view.start', $c, \Illuminate\Http\Request::create('/conversation/' . $c->id, 'GET', [], [], [], ['REMOTE_ADDR' => '10.1.2.3']));

        $row = AccessLog::firstOrFail();
        $this->assertSame('view', $row->action);
        $this->assertSame((int) $u->id, (int) $row->user_id);
        $this->assertSame('Dana Test', $row->user_name);
        $this->assertSame((int) $c->id, (int) $row->conversation_id);
        $this->assertSame((int) $c->number, (int) $row->conversation_number);
        $this->assertSame($c->customer_email, $row->customer_email);
        $this->assertSame('10.1.2.3', $row->ip);
        $this->assertSame(self::NOW, $row->created_at->format('Y-m-d H:i:s'));
        // Nothing of the conversation's content is in the row.
        $this->assertStringNotContainsString('Secret', json_encode($row->getAttributes()));
    }

    public function test_view_without_a_signed_in_user_records_nothing()
    {
        \Eventy::action('conversation.view.start', $this->conversation(), request());
        $this->assertSame(0, AccessLog::count());
    }

    public function test_repeat_views_within_ten_minutes_are_one_row()
    {
        $c = $this->conversation();
        $u = $this->agent();
        AccessLogger::recordView($c, $u);
        Clock::freeze('2026-06-15 12:05:00');
        AccessLogger::recordView($c, $u);
        Clock::freeze('2026-06-15 12:10:00');
        AccessLogger::recordView($c, $u);

        $this->assertSame(1, AccessLog::count());
        $row = AccessLog::first();
        $this->assertSame(3, (int) $row->view_count);
        $this->assertSame('2026-06-15 12:00:00', $row->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-15 12:10:00', $row->last_seen_at->format('Y-m-d H:i:s'));
    }

    public function test_window_is_measured_from_the_last_view_and_exactly_ten_minutes_still_counts()
    {
        $c = $this->conversation();
        $u = $this->agent();
        AccessLogger::recordView($c, $u);
        Clock::freeze('2026-06-15 12:10:00');
        AccessLogger::recordView($c, $u);
        $this->assertSame(1, AccessLog::count());

        Clock::freeze('2026-06-15 12:20:01');
        AccessLogger::recordView($c, $u);
        $this->assertSame(2, AccessLog::count());
    }

    public function test_different_user_or_conversation_gets_its_own_row()
    {
        $c1 = $this->conversation();
        $c2 = $this->conversation();
        $u1 = $this->agent();
        $u2 = $this->agent();
        AccessLogger::recordView($c1, $u1);
        AccessLogger::recordView($c1, $u2);
        AccessLogger::recordView($c2, $u1);
        $this->assertSame(3, AccessLog::count());
    }

    public function test_export_rows_are_not_folded_into_views()
    {
        $c = $this->conversation();
        $u = $this->admin();
        AccessLogger::recordView($c, $u);
        AccessLogger::recordExport($u, 'Access log CSV', 7);
        AccessLogger::recordView($c, $u);
        $this->assertSame(1, AccessLog::where('action', 'view')->count());
        $this->assertSame('Access log CSV (7 rows)', AccessLog::where('action', 'export')->value('detail'));
    }

    private function seedRows()
    {
        $a = $this->agent('Alice');
        $b = $this->agent('Bob');
        $mb = $this->makeMailbox();
        $rows = [
            [$a, 101, 'one@example.test', '2026-06-01 09:00:00'],
            [$a, 102, 'two@example.test', '2026-06-10 09:00:00'],
            [$b, 101, 'one@example.test', '2026-06-10 23:59:59'],
            [$b, 103, 'three@example.test', '2026-06-11 00:00:00'],
        ];
        foreach ($rows as $r) {
            AccessLog::create([
                'action' => 'view', 'user_id' => $r[0]->id, 'user_name' => $r[0]->getFullName(),
                'conversation_id' => $r[1], 'conversation_number' => $r[1], 'mailbox_id' => $mb->id,
                'customer_email' => $r[2], 'created_at' => $r[3], 'last_seen_at' => $r[3],
            ]);
        }
        return [$a, $b];
    }

    private function numbers(array $filters)
    {
        return AccessLogger::query(AccessLogger::filters($filters))->pluck('conversation_number')->map(function ($n) {
            return (int) $n;
        })->all();
    }

    public function test_filter_by_user()
    {
        list($a, $b) = $this->seedRows();
        $this->assertSame([102, 101], $this->numbers(['user' => (string) $a->id]));
        $this->assertSame([103, 101], $this->numbers(['user' => (string) $b->id]));
    }

    public function test_filter_by_date_range_includes_whole_days()
    {
        $this->seedRows();
        $this->assertSame([101, 102], $this->numbers(['from' => '2026-06-10', 'to' => '2026-06-10']));
        $this->assertSame([103], $this->numbers(['from' => '2026-06-11']));
        $this->assertSame([101], $this->numbers(['to' => '2026-06-09']));
    }

    public function test_filter_by_conversation_number_with_or_without_hash()
    {
        $this->seedRows();
        $this->assertSame([101, 101], $this->numbers(['number' => '101']));
        $this->assertSame([101, 101], $this->numbers(['number' => '#101']));
    }

    public function test_filter_by_customer_email_ignores_case()
    {
        $this->seedRows();
        $this->assertSame([102], $this->numbers(['customer' => 'TWO@Example.test']));
    }

    public function test_combined_filters()
    {
        list($a) = $this->seedRows();
        $this->assertSame([101], $this->numbers(['user' => (string) $a->id, 'number' => '101']));
    }

    public function test_malformed_filters_are_dropped()
    {
        $this->assertSame([], AccessLogger::filters(['user' => '1 OR 1=1', 'from' => '2026-13-45', 'to' => 'yesterday', 'number' => 'abc', 'action' => 'delete']));
    }

    public function test_prune_deletes_rows_older_than_the_setting_and_keeps_purge_records()
    {
        Settings::setLogRetentionDays(100);
        $old = AccessLog::create(['action' => 'view', 'created_at' => '2026-03-01 00:00:00', 'last_seen_at' => '2026-03-07 11:59:59']);
        $edge = AccessLog::create(['action' => 'view', 'created_at' => '2026-03-07 12:00:00', 'last_seen_at' => '2026-03-07 12:00:00']);
        // Created long ago but seen recently: kept, pruning goes by last_seen_at.
        $recent = AccessLog::create(['action' => 'view', 'created_at' => '2025-01-01 00:00:00', 'last_seen_at' => '2026-06-01 00:00:00']);
        Purge::create(['years' => 7, 'requested_count' => 1, 'purged_count' => 1, 'outcome' => 'done', 'created_at' => '2010-01-01 00:00:00']);

        $this->assertSame(0, \Artisan::call('audit:prune'));

        $this->assertNull(AccessLog::find($old->id));
        $this->assertNotNull(AccessLog::find($edge->id));
        $this->assertNotNull(AccessLog::find($recent->id));
        $this->assertSame(1, Purge::count());
    }

    public function test_a_stored_value_below_the_floor_is_raised_on_read()
    {
        \Option::set(Settings::LOG_DAYS, 3);
        $this->assertSame(30, Settings::logRetentionDays());
    }

    public function test_prune_is_scheduled_daily_through_cores_schedule_filter()
    {
        $found = [];
        foreach (app(\Illuminate\Console\Scheduling\Schedule::class)->events() as $e) {
            if (strpos((string) $e->command, 'audit:prune') !== false) {
                $found[] = $e->expression;
            }
        }
        $this->assertSame(['17 3 * * * *'], $found);
    }

    public function test_log_retention_defaults_to_400_and_never_goes_below_30_days()
    {
        $this->assertSame(400, Settings::logRetentionDays());
        $this->assertSame(30, Settings::setLogRetentionDays(5));
        $this->assertSame(30, Settings::logRetentionDays());

        $kept = AccessLog::create(['action' => 'view', 'created_at' => '2026-05-17 12:00:00', 'last_seen_at' => '2026-05-17 12:00:00']);
        $gone = AccessLog::create(['action' => 'view', 'created_at' => '2026-05-15 12:00:00', 'last_seen_at' => '2026-05-15 12:00:00']);
        $this->assertSame(1, AccessLogger::prune());
        $this->assertNotNull(AccessLog::find($kept->id));
        $this->assertNull(AccessLog::find($gone->id));
    }
}

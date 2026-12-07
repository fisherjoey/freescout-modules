<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Tests\Feature;

use App\Conversation;
use Modules\Audit\Services\Clock;
use Modules\Audit\Services\Retention;
use Modules\Audit\Services\Settings;
use Modules\Audit\Tests\TestCase;

/** Eligibility maths. "Now" is 2026-06-15 12:00:00 UTC. */
class RetentionTest extends TestCase
{
    private function eligible()
    {
        return Retention::eligibleIds(100000);
    }

    public function test_retention_is_off_by_default_and_nothing_is_eligible()
    {
        $this->conv($this->makeMailbox(), ['closed_at' => '1990-01-01 00:00:00']);
        $this->assertNull(Settings::retentionYears());
        $this->assertNull(Retention::cutoff());
        $this->assertNull(Retention::eligibleQuery());
        $this->assertSame([], $this->eligible());
        $this->assertSame(0, Retention::count());
        $this->assertSame([], Retention::byMailbox());
        $this->assertSame([], Retention::csvRows());
    }

    public function test_zero_or_empty_years_turns_it_off()
    {
        $this->setYears(7);
        $this->assertSame(7, Settings::retentionYears());
        $this->setYears(0);
        $this->assertNull(Settings::retentionYears());
        $this->setYears(7);
        $this->setYears('');
        $this->assertNull(Settings::retentionYears());
    }

    public function test_boundary_exactly_n_years_ago_is_not_eligible_one_second_earlier_is()
    {
        $mb = $this->makeMailbox();
        $this->setYears(7);
        $exact = $this->conv($mb, ['closed_at' => '2019-06-15 12:00:00']);
        $before = $this->conv($mb, ['closed_at' => '2019-06-15 11:59:59']);
        $after = $this->conv($mb, ['closed_at' => '2019-06-15 12:00:01']);

        $this->assertSame('2019-06-15 12:00:00', Retention::cutoff()->format('Y-m-d H:i:s'));
        $this->assertSame([$before], $this->eligible());
        $this->assertNotContains($exact, $this->eligible());
        $this->assertNotContains($after, $this->eligible());
    }

    public function test_moving_the_clock_one_second_makes_the_boundary_conversation_eligible()
    {
        $mb = $this->makeMailbox();
        $this->setYears(7);
        $exact = $this->conv($mb, ['closed_at' => '2019-06-15 12:00:00']);
        $this->assertSame([], $this->eligible());
        Clock::freeze('2026-06-15 12:00:01');
        $this->assertSame([$exact], $this->eligible());
    }

    public function test_leap_day_cutoff_does_not_overflow_into_march()
    {
        Clock::freeze('2028-02-29 10:00:00');
        $this->setYears(1);
        $this->assertSame('2027-02-28 10:00:00', Retention::cutoff()->format('Y-m-d H:i:s'));
        $mb = $this->makeMailbox();
        $march = $this->conv($mb, ['closed_at' => '2027-03-01 00:00:00']);
        $this->assertNotContains($march, $this->eligible());
    }

    public function test_only_closed_status_is_eligible()
    {
        $mb = $this->makeMailbox();
        $this->setYears(1);
        $old = '2020-01-01 00:00:00';
        $closed = $this->conv($mb, ['closed_at' => $old]);
        $this->conv($mb, ['closed_at' => $old, 'status' => Conversation::STATUS_ACTIVE]);
        $this->conv($mb, ['closed_at' => $old, 'status' => Conversation::STATUS_PENDING]);
        $this->conv($mb, ['closed_at' => $old, 'status' => Conversation::STATUS_SPAM]);
        $this->conv($mb, ['status' => Conversation::STATUS_CLOSED]); // closed with no date
        $this->assertSame([$closed], $this->eligible());
    }

    public function test_counts_are_grouped_by_mailbox()
    {
        $a = $this->makeMailbox();
        $b = $this->makeMailbox();
        $this->setYears(2);
        $this->conv($a, ['closed_at' => '2020-01-01 00:00:00']);
        $this->conv($a, ['closed_at' => '2021-01-01 00:00:00']);
        $this->conv($b, ['closed_at' => '2022-01-01 00:00:00']);
        $this->conv($b, ['closed_at' => '2025-01-01 00:00:00']); // too recent

        $groups = collect(Retention::byMailbox())->keyBy('mailbox_id');
        $this->assertSame(2, $groups[$a->id]['count']);
        $this->assertSame(1, $groups[$b->id]['count']);
        $this->assertSame($a->name, $groups[$a->id]['mailbox']);
        $this->assertSame(3, Retention::count());
    }

    public function test_purge_order_is_oldest_closed_first()
    {
        $mb = $this->makeMailbox();
        $this->setYears(1);
        $c2 = $this->conv($mb, ['closed_at' => '2021-01-01 00:00:00']);
        $c1 = $this->conv($mb, ['closed_at' => '2020-01-01 00:00:00']);
        $c3 = $this->conv($mb, ['closed_at' => '2022-01-01 00:00:00']);
        $this->assertSame([$c1, $c2], Retention::eligibleIds(2));
    }

    public function test_csv_rows_list_number_subject_customer_and_closed_date()
    {
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $this->setYears(1);
        $id = $this->conv($mb, ['closed_at' => '2020-01-02 03:04:05', 'customer' => $cust, 'subject' => '=cmd|calc', 'number' => 4242]);
        $rows = Retention::csvRows();
        $this->assertCount(1, $rows);
        // The number users see, as the conversation model reports it.
        $shown = (int) \App\Conversation::find($id)->number;
        $this->assertSame([$mb->name, $shown, '=cmd|calc', $cust->first_name . ' Test', $cust->getMainEmail(), '2020-01-02 03:04:05'], array_slice($rows[0], 0, 6));
    }

    // ClientFiles branches.

    public function test_client_files_tables_are_detected_when_present()
    {
        $this->assertTrue(\Schema::hasTable('cf_files'), 'test database should have the ClientFiles tables');
        $this->assertTrue(Retention::hasClientFiles());
    }

    public function test_conversation_without_a_file_is_judged_on_its_own()
    {
        $this->setYears(3);
        $c = $this->conv($this->makeMailbox(), ['closed_at' => '2020-01-01 00:00:00']);
        $this->assertSame([$c], $this->eligible());
    }

    public function test_conversation_in_an_open_file_is_not_eligible()
    {
        $this->setYears(3);
        $c = $this->conv($this->makeMailbox(), ['closed_at' => '2020-01-01 00:00:00']);
        $this->fileFor($c, null);
        $this->assertSame([], $this->eligible());
    }

    public function test_conversation_in_a_recently_closed_file_is_not_eligible()
    {
        $this->setYears(3);
        $c = $this->conv($this->makeMailbox(), ['closed_at' => '2020-01-01 00:00:00']);
        $this->fileFor($c, '2024-01-01 00:00:00');
        $this->assertSame([], $this->eligible());
    }

    public function test_file_closed_exactly_n_years_ago_is_not_enough_one_second_earlier_is()
    {
        $this->setYears(3);
        $mb = $this->makeMailbox();
        $c1 = $this->conv($mb, ['closed_at' => '2020-01-01 00:00:00']);
        $this->fileFor($c1, '2023-06-15 12:00:00');
        $c2 = $this->conv($mb, ['closed_at' => '2020-01-01 00:00:00']);
        $this->fileFor($c2, '2023-06-15 11:59:59');
        $this->assertSame([$c2], $this->eligible());
    }

    public function test_old_file_does_not_make_a_recent_conversation_eligible()
    {
        $this->setYears(3);
        $c = $this->conv($this->makeMailbox(), ['closed_at' => '2025-01-01 00:00:00']);
        $this->fileFor($c, '2019-01-01 00:00:00');
        $this->assertSame([], $this->eligible());
    }

    public function test_closed_files_past_retention_are_listed()
    {
        $this->setYears(3);
        $mb = $this->makeMailbox();
        $c = $this->conv($mb, ['closed_at' => '2019-01-01 00:00:00']);
        $old = $this->fileFor($c, '2019-02-01 00:00:00');
        $this->fileFor($this->conv($mb, ['closed_at' => '2019-01-01 00:00:00']), '2025-02-01 00:00:00');
        $this->fileFor($this->conv($mb, ['closed_at' => '2019-01-01 00:00:00']), null);

        // A link left behind by a module that does not clean up is not counted.
        \DB::table('cf_file_conversations')->insert(['conversation_id' => 99999999, 'file_id' => $old]);

        $files = Retention::closedFiles();
        $this->assertSame([$old], array_map(function ($f) {
            return (int) $f->id;
        }, $files));
        $this->assertSame(1, (int) $files[0]->conversations);
        $this->assertSame(1, Retention::closedFilesCount());
        $this->assertSame('2019-02-01 00:00:00', Retention::csvRows()[0][6]);
    }

    public function test_without_client_files_the_file_rules_are_skipped_and_nothing_breaks()
    {
        Retention::useClientFiles(false);
        $this->setYears(3);
        $c = $this->conv($this->makeMailbox(), ['closed_at' => '2020-01-01 00:00:00']);
        $this->fileFor($c, null); // would block it if ClientFiles were considered
        $this->assertSame([$c], $this->eligible());
        $this->assertSame([], Retention::closedFiles());
        $this->assertSame(0, Retention::closedFilesCount());
        $this->assertSame('', Retention::csvRows()[0][6]);
    }
}

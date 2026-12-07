<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\TestCase;

class FiltersTest extends TestCase
{
    private function span($f)
    {
        return $f->from->format('Y-m-d') . '..' . $f->to->format('Y-m-d');
    }

    public function test_default_is_last_30_days_ending_today()
    {
        $f = $this->filters($this->admin());
        $this->assertSame('30d', $f->preset);
        $this->assertSame('2026-05-17..2026-06-15', $this->span($f));
        $this->assertSame('00:00:00', $f->from->format('H:i:s'));
        $this->assertSame('23:59:59', $f->to->format('H:i:s'));
        $this->assertCount(30, $f->days());
    }

    public function test_presets()
    {
        $u = $this->admin();
        $this->assertSame('2026-06-09..2026-06-15', $this->span($this->filters($u, ['preset' => '7d'])));
        $this->assertSame('2026-06-01..2026-06-15', $this->span($this->filters($u, ['preset' => 'month'])));
        $this->assertSame('2026-05-17..2026-06-15', $this->span($this->filters($u, ['preset' => 'bogus'])));
    }

    public function test_custom_range_is_used_and_reversed_dates_are_swapped()
    {
        $u = $this->admin();
        $this->assertSame('2026-03-01..2026-03-31', $this->span($this->range($u, '2026-03-01', '2026-03-31')));
        $this->assertSame('2026-03-01..2026-03-31', $this->span($this->range($u, '2026-03-31', '2026-03-01')));
    }

    public function test_invalid_custom_dates_fall_back_to_30_days()
    {
        $u = $this->admin();
        foreach ([['2026-02-30', '2026-03-01'], ['yesterday', '2026-03-01'], ['2026-3-1', '2026-03-05'],
                  ["2026-01-01' OR 1=1", '2026-01-02'], ['1999-12-31', '2026-01-01']] as $pair) {
            $f = $this->range($u, $pair[0], $pair[1]);
            $this->assertTrue($f->invalidDates, implode(' ', $pair));
            $this->assertSame('30d', $f->preset);
            $this->assertSame('2026-05-17..2026-06-15', $this->span($f));
        }
        $f = $this->filters($u, ['preset' => 'custom', 'from' => ['2026-01-01'], 'to' => '2026-01-05']);
        $this->assertTrue($f->invalidDates);
    }

    public function test_future_dates_are_clamped_to_today()
    {
        $f = $this->range($this->admin(), '2026-06-10', '2030-01-01');
        $this->assertSame('2026-06-10..2026-06-15', $this->span($f));
        $f = $this->range($this->admin(), '2027-01-01', '2027-02-01');
        $this->assertSame('2026-06-15..2026-06-15', $this->span($f));
    }

    public function test_range_longer_than_366_days_is_clamped()
    {
        $f = $this->range($this->admin(), '2020-01-01', '2026-06-15');
        $this->assertSame('2025-06-15..2026-06-15', $this->span($f));
        $this->assertCount(366, $f->days());
    }

    public function test_stuck_days_is_validated_and_clamped()
    {
        $u = $this->admin();
        $this->assertSame(5, $this->filters($u)->stuckDays);
        $this->assertSame(12, $this->filters($u, ['stuck_days' => '12'])->stuckDays);
        $this->assertSame(1, $this->filters($u, ['stuck_days' => '0'])->stuckDays);
        $this->assertSame(365, $this->filters($u, ['stuck_days' => '99999'])->stuckDays);
        $this->assertSame(5, $this->filters($u, ['stuck_days' => '-3'])->stuckDays);
        $this->assertSame(5, $this->filters($u, ['stuck_days' => '3 days'])->stuckDays);
        $this->assertSame(5, $this->filters($u, ['stuck_days' => ['7']])->stuckDays);
    }

    public function test_mailbox_parameter_must_be_a_viewable_mailbox_id()
    {
        $a = $this->makeMailbox();
        $b = $this->makeMailbox();
        $u = $this->agent([$a]);

        $f = $this->filters($u, ['mailbox' => (string) $a->id]);
        $this->assertSame($a->id, $f->mailboxId);
        $this->assertSame([$a->id], $f->mailboxIds);

        foreach ([(string) $b->id, $a->id . ' OR 1=1', 'abc', '', [$b->id], '99999999'] as $bad) {
            $f = $this->filters($u, ['mailbox' => $bad]);
            $this->assertNull($f->mailboxId);
            $this->assertSame([$a->id], $f->mailboxIds, 'mailbox=' . json_encode($bad));
        }
    }

    public function test_query_round_trips_custom_range_and_mailbox()
    {
        $a = $this->makeMailbox();
        $u = $this->agent([$a]);
        $f = $this->range($u, '2026-04-01', '2026-04-10', ['mailbox' => $a->id]);
        $this->assertSame(['preset' => 'custom', 'from' => '2026-04-01', 'to' => '2026-04-10', 'mailbox' => $a->id], $f->query());
    }

    public function test_database_bounds_use_viewer_timezone()
    {
        $u = $this->admin();
        $u->timezone = 'America/Edmonton';
        $u->save();
        $f = $this->range($u, '2026-06-01', '2026-06-02');
        // Edmonton is UTC-6 in June.
        $this->assertSame('2026-06-01 06:00:00', $f->fromDb());
        $this->assertSame('2026-06-03 05:59:59', $f->toDb());
    }
}

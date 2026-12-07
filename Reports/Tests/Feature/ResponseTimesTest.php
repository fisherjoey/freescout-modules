<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use App\Conversation;
use App\Thread;
use Modules\Reports\Tests\TestCase;

class ResponseTimesTest extends TestCase
{
    private function fixture()
    {
        $mb = $this->makeMailbox();
        $u = $this->admin();
        $t0 = '2026-06-02 09:00:00';

        $c1 = $this->conv($mb, $t0, ['closed_at' => '2026-06-03 09:00:00']); // closed after 24 h
        $this->reply($c1, $u, '2026-06-02 10:00:00');                       // 1 h
        $this->reply($c1, $u, '2026-06-02 14:00:00');                       // later reply, ignored

        $c2 = $this->conv($mb, $t0, ['status' => Conversation::STATUS_ACTIVE, 'closed_at' => '2026-06-04 09:00:00']); // reopened
        $this->reply($c2, $u, '2026-06-02 11:00:00');                       // 2 h

        $c3 = $this->conv($mb, $t0, ['closed_at' => '2026-06-02 21:00:00']); // closed after 12 h
        $this->reply($c3, $u, '2026-06-02 09:15:00', ['state' => Thread::STATE_DRAFT]); // draft, ignored
        $this->reply($c3, $u, '2026-06-02 12:00:00');                       // 3 h

        $c4 = $this->conv($mb, $t0);
        $this->reply($c4, $u, '2026-06-02 09:30:00', ['type' => Thread::TYPE_NOTE]); // note, ignored
        $this->reply($c4, null, '2026-06-02 09:45:00', ['type' => Thread::TYPE_CUSTOMER]); // customer, ignored
        $this->reply($c4, $u, '2026-06-02 19:00:00');                       // 10 h

        $this->conv($mb, $t0);                                              // no reply yet

        // Started by a team member: not a "first reply" case.
        $out = $this->conv($mb, $t0, ['source_via' => Thread::PERSON_USER]);
        $this->reply($out, $u, $t0);

        // Created before the range: not in the first-reply cohort, but it closed in the range.
        $old = $this->conv($mb, '2026-05-20 09:00:00', ['closed_at' => '2026-06-03 09:00:00']); // 14 days
        $this->reply($old, $u, '2026-05-20 09:05:00');

        return [$mb, $u];
    }

    public function test_exact_medians_and_p90()
    {
        list($mb, $u) = $this->fixture();
        $r = $this->svc->responseTimes($this->range($u, '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]));

        // First replies: 1 h, 2 h, 3 h, 10 h. Median (2+3)/2, p90 rank ceil(3.6) = 4.
        $this->assertSame(4, $r['first_reply']['count']);
        $this->assertSame(1, $r['first_reply']['awaiting']);
        $this->assertSame(2.5, $r['first_reply']['median_hours']);
        $this->assertSame(10.0, $r['first_reply']['p90_hours']);

        // Closed in range and still closed: 12 h, 24 h, 336 h. Reopened c2 excluded.
        $this->assertSame(3, $r['close']['count']);
        $this->assertSame(24.0, $r['close']['median_hours']);
    }

    public function test_first_reply_seconds_are_exact()
    {
        list($mb, $u) = $this->fixture();
        $fr = $this->svc->firstReplySeconds($this->range($u, '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]));
        $s = $fr['seconds'];
        sort($s);
        $this->assertSame([3600, 7200, 10800, 36000], $s);
        $close = $this->svc->closeSeconds($this->range($u, '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]));
        sort($close);
        $this->assertSame([43200, 86400, 1209600], $close);
    }

    public function test_one_data_point()
    {
        $mb = $this->makeMailbox();
        $u = $this->admin();
        $c = $this->conv($mb, '2026-06-05 08:00:00', ['closed_at' => '2026-06-05 08:45:00']);
        $this->reply($c, $u, '2026-06-05 09:30:00');

        $r = $this->svc->responseTimes($this->range($u, '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]));
        $this->assertSame(1.5, $r['first_reply']['median_hours']);
        $this->assertSame(1.5, $r['first_reply']['p90_hours']);
        $this->assertSame(0.75, $r['close']['median_hours']);
        $this->assertSame(1, $r['close']['count']);
    }

    public function test_empty_range_has_no_numbers()
    {
        $mb = $this->makeMailbox();
        $r = $this->svc->responseTimes($this->range($this->admin(), '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]));
        $this->assertSame(['count' => 0, 'awaiting' => 0, 'median_hours' => null, 'p90_hours' => null], $r['first_reply']);
        $this->assertSame(['count' => 0, 'median_hours' => null], $r['close']);
    }

    public function test_only_unanswered_conversations()
    {
        $mb = $this->makeMailbox();
        $this->conv($mb, '2026-06-05 08:00:00');
        $this->conv($mb, '2026-06-06 08:00:00');
        $r = $this->svc->responseTimes($this->range($this->admin(), '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]));
        $this->assertSame(0, $r['first_reply']['count']);
        $this->assertSame(2, $r['first_reply']['awaiting']);
        $this->assertNull($r['first_reply']['median_hours']);
    }

    public function test_ties_in_reply_times()
    {
        $mb = $this->makeMailbox();
        $u = $this->admin();
        foreach ([7200, 7200, 7200, 3600] as $i => $secs) {
            $created = \Carbon\Carbon::parse('2026-06-03 08:00:00')->addMinutes($i);
            $c = $this->conv($mb, $created->format('Y-m-d H:i:s'));
            $this->reply($c, $u, $created->copy()->addSeconds($secs)->format('Y-m-d H:i:s'));
        }
        $r = $this->svc->responseTimes($this->range($u, '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]));
        $this->assertSame(2.0, $r['first_reply']['median_hours']);
        $this->assertSame(2.0, $r['first_reply']['p90_hours']);
    }
}

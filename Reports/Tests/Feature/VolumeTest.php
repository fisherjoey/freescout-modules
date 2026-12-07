<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use App\Conversation;
use Modules\Reports\Tests\TestCase;

class VolumeTest extends TestCase
{
    public function test_counts_created_and_closed_per_day()
    {
        $mb = $this->makeMailbox();
        $u = $this->admin();
        $this->conv($mb, '2026-06-01 00:00:00');                       // first second of the range
        $this->conv($mb, '2026-06-01 15:00:00', ['closed_at' => '2026-06-02 10:00:00']);
        $this->conv($mb, '2026-06-03 23:59:59');                       // last second of the range
        $this->conv($mb, '2026-06-04 00:00:00');                       // outside
        $this->conv($mb, '2026-05-31 23:59:59');                       // outside
        // Closed, then reopened: closed_at stays set by core but it is not closed now.
        $this->conv($mb, '2026-05-20 09:00:00', ['status' => Conversation::STATUS_ACTIVE, 'closed_at' => '2026-06-02 11:00:00']);
        // Created before the range, closed inside it.
        $this->conv($mb, '2026-05-20 09:00:00', ['closed_at' => '2026-06-03 08:00:00']);

        $v = $this->svc->volume($this->range($u, '2026-06-01', '2026-06-03', ['mailbox' => $mb->id]));

        $this->assertSame([
            '2026-06-01' => [2, 0],
            '2026-06-02' => [0, 1],
            '2026-06-03' => [1, 1],
        ], $this->byDate($v));
        $this->assertSame(3, $v['total_created']);
        $this->assertSame(2, $v['total_closed']);
        $this->assertSame(2, $v['max']);
    }

    public function test_deleted_draft_and_spam_conversations_are_ignored()
    {
        $mb = $this->makeMailbox();
        $this->conv($mb, '2026-06-01 10:00:00', ['state' => Conversation::STATE_DELETED, 'closed_at' => '2026-06-01 11:00:00']);
        $this->conv($mb, '2026-06-01 10:00:00', ['state' => Conversation::STATE_DRAFT]);
        $this->conv($mb, '2026-06-01 10:00:00', ['status' => Conversation::STATUS_SPAM]);
        $this->conv($mb, '2026-06-01 10:00:00');

        $v = $this->svc->volume($this->range($this->admin(), '2026-06-01', '2026-06-01', ['mailbox' => $mb->id]));
        $this->assertSame(['2026-06-01' => [1, 0]], $this->byDate($v));
    }

    public function test_empty_range_gives_zero_days_not_an_error()
    {
        $mb = $this->makeMailbox();
        $v = $this->svc->volume($this->range($this->admin(), '2026-06-10', '2026-06-12', ['mailbox' => $mb->id]));
        $this->assertSame(['2026-06-10' => [0, 0], '2026-06-11' => [0, 0], '2026-06-12' => [0, 0]], $this->byDate($v));
        $this->assertSame(0, $v['max']);
    }

    public function test_days_are_cut_in_the_viewers_timezone()
    {
        $mb = $this->makeMailbox();
        $u = $this->admin();
        $u->timezone = 'America/Edmonton'; // UTC-6 in June
        $u->save();
        $this->conv($mb, '2026-06-02 03:00:00'); // June 1, 21:00 local
        $this->conv($mb, '2026-06-02 07:00:00'); // June 2, 01:00 local

        $v = $this->svc->volume($this->range($u, '2026-06-01', '2026-06-02', ['mailbox' => $mb->id]));
        $this->assertSame(['2026-06-01' => [1, 0], '2026-06-02' => [1, 0]], $this->byDate($v));
    }

    public function test_closed_through_core_change_status_is_counted_today()
    {
        // Uses core's own Conversation::changeStatus(), which stamps closed_at with the real clock.
        $this->svc->setNow(\Carbon\Carbon::now());
        $mb = $this->makeMailbox();
        $u = $this->admin();
        $c = $this->incoming($mb, $this->makeCustomer());
        $c->changeStatus(Conversation::STATUS_CLOSED, $u);

        $v = $this->svc->volume($this->filters($u, ['preset' => '7d', 'mailbox' => $mb->id]));
        $this->assertSame(1, $v['total_created']);
        $this->assertSame(1, $v['total_closed']);
        $this->assertSame($u->id, (int) $c->fresh()->closed_by_user_id);
    }
}

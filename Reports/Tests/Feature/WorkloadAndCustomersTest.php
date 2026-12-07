<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use App\Conversation;
use App\Thread;
use Modules\Reports\Tests\TestCase;

class WorkloadAndCustomersTest extends TestCase
{
    private function row(array $rows, $userId)
    {
        foreach ($rows as $r) {
            if ($r['user_id'] === $userId) {
                return [$r['assigned'], $r['replies'], $r['closed']];
            }
        }
        return null;
    }

    public function test_workload_per_person()
    {
        $mb = $this->makeMailbox();
        $admin = $this->admin();
        $ann = $this->agent([$mb], 'Ann');
        $bob = $this->agent([$mb], 'Bob');

        // Ann: 2 active + 1 pending assigned now; closed and spam ones do not count.
        $this->conv($mb, '2026-01-01 00:00:00', ['user_id' => $ann->id]);
        $this->conv($mb, '2026-06-10 00:00:00', ['user_id' => $ann->id]);
        $this->conv($mb, '2026-06-10 00:00:00', ['user_id' => $ann->id, 'status' => Conversation::STATUS_PENDING]);
        $this->conv($mb, '2026-06-10 00:00:00', ['user_id' => $ann->id, 'closed_at' => '2026-06-11 00:00:00']);
        $this->conv($mb, '2026-06-10 00:00:00', ['user_id' => $ann->id, 'status' => Conversation::STATUS_SPAM]);

        // Ann's replies: 3 in range; one before, one note and one draft do not count.
        $c = $this->conv($mb, '2026-05-01 00:00:00');
        $this->reply($c, $ann, '2026-06-01 00:00:00');
        $this->reply($c, $ann, '2026-06-05 00:00:00');
        $this->reply($c, $ann, '2026-06-14 23:59:59');
        $this->reply($c, $ann, '2026-05-31 23:59:59');
        $this->reply($c, $ann, '2026-06-05 00:00:00', ['type' => Thread::TYPE_NOTE]);
        $this->reply($c, $ann, '2026-06-05 00:00:00', ['state' => Thread::STATE_DRAFT]);

        // Bob closed 2 in range; one reopened since; one closed before the range.
        $this->conv($mb, '2026-06-01 00:00:00', ['closed_at' => '2026-06-02 00:00:00', 'closed_by' => $bob->id]);
        $this->conv($mb, '2026-06-01 00:00:00', ['closed_at' => '2026-06-03 00:00:00', 'closed_by' => $bob->id]);
        $this->conv($mb, '2026-06-01 00:00:00', ['closed_at' => '2026-06-03 00:00:00', 'closed_by' => $bob->id, 'status' => Conversation::STATUS_ACTIVE]);
        $this->conv($mb, '2026-05-01 00:00:00', ['closed_at' => '2026-05-02 00:00:00', 'closed_by' => $bob->id]);

        $rows = $this->svc->workload($this->range($admin, '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]));

        $this->assertSame([3, 3, 0], $this->row($rows, $ann->id));
        $this->assertSame([0, 0, 2], $this->row($rows, $bob->id));
        $this->assertSame([0, 0, 0], $this->row($rows, $admin->id));
    }

    public function test_busiest_customers_top_10_with_stable_tie_order()
    {
        $mb = $this->makeMailbox();
        $custs = [];
        for ($i = 0; $i < 12; $i++) {
            $custs[$i] = $this->makeCustomer();
        }
        // Customer 0: 5, customer 1: 3, customers 2..11: 1 each.
        for ($i = 0; $i < 5; $i++) {
            $this->conv($mb, '2026-06-05 10:00:00', ['customer' => $custs[0]]);
        }
        for ($i = 0; $i < 3; $i++) {
            $this->conv($mb, '2026-06-05 10:00:00', ['customer' => $custs[1]]);
        }
        for ($i = 2; $i < 12; $i++) {
            $this->conv($mb, '2026-06-05 10:00:00', ['customer' => $custs[$i]]);
        }
        // Outside the range and spam: do not count.
        $this->conv($mb, '2026-05-01 10:00:00', ['customer' => $custs[11]]);
        $this->conv($mb, '2026-06-05 10:00:00', ['customer' => $custs[11], 'status' => Conversation::STATUS_SPAM]);

        $rows = $this->svc->busiestCustomers($this->range($this->admin(), '2026-06-01', '2026-06-14', ['mailbox' => $mb->id]));

        $this->assertCount(10, $rows);
        $this->assertSame([$custs[0]->id, 5], [$rows[0]['customer_id'], $rows[0]['conversations']]);
        $this->assertSame([$custs[1]->id, 3], [$rows[1]['customer_id'], $rows[1]['conversations']]);
        // Ties broken by customer id: customers 2..9 fill the remaining 8 places.
        $this->assertSame(array_map(function ($c) {
            return $c->id;
        }, array_slice($custs, 2, 8)), array_column(array_slice($rows, 2), 'customer_id'));
        $this->assertSame($custs[0]->getMainEmail(), $rows[0]['email']);
    }

    public function test_busiest_customers_empty_range()
    {
        $mb = $this->makeMailbox();
        $this->assertSame([], $this->svc->busiestCustomers($this->range($this->admin(), '2026-06-01', '2026-06-14', ['mailbox' => $mb->id])));
    }
}

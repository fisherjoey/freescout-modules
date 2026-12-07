<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\TestCase;

/**
 * A user must never see counts or names from a mailbox they cannot access.
 */
class ScopingTest extends TestCase
{
    private $a;
    private $b;
    private $secret;

    private function fixture()
    {
        $this->a = $this->makeMailbox();
        $this->b = $this->makeMailbox();
        $boss = $this->admin();
        $visible = $this->makeCustomer();
        $this->secret = \App\Customer::create('secret@example.test', ['first_name' => 'Hidden', 'last_name' => 'Client']);

        $ca = $this->conv($this->a, '2026-06-02 09:00:00', ['customer' => $visible, 'closed_at' => '2026-06-02 12:00:00']);
        $this->reply($ca, $boss, '2026-06-02 10:00:00');                      // 1 h

        foreach ([1, 2, 3] as $i) {                                         // mailbox B: 3 conversations
            $cb = $this->conv($this->b, '2026-06-03 09:00:00', ['customer' => $this->secret, 'closed_at' => '2026-06-04 09:00:00']);
            $this->reply($cb, $boss, '2026-06-03 19:00:00');                  // 10 h
        }
    }

    public function test_agent_sees_only_their_mailbox_in_every_report()
    {
        $this->fixture();
        $agent = $this->agent([$this->a]);
        $f = $this->range($agent, '2026-06-01', '2026-06-14');

        $this->assertSame([$this->a->id], $f->mailboxIds);
        $v = $this->svc->volume($f);
        $this->assertSame(1, $v['total_created']);
        $this->assertSame(1, $v['total_closed']);

        $r = $this->svc->responseTimes($f);
        $this->assertSame(1, $r['first_reply']['count']);
        $this->assertSame(1.0, $r['first_reply']['median_hours']);
        $this->assertSame(1, $r['close']['count']);

        $names = array_column($this->svc->busiestCustomers($f), 'name');
        $this->assertCount(1, $names);
        $this->assertNotContains('Hidden Client', $names);
    }

    public function test_agent_cannot_widen_scope_with_mailbox_parameter()
    {
        $this->fixture();
        $agent = $this->agent([$this->a]);
        $f = $this->range($agent, '2026-06-01', '2026-06-14', ['mailbox' => $this->b->id]);

        $this->assertSame(1, $this->svc->volume($f)['total_created']);
        $this->assertNotContains($this->secret->id, array_column($this->svc->busiestCustomers($f), 'customer_id'));
    }

    public function test_user_without_mailboxes_sees_nothing()
    {
        $this->fixture();
        $f = $this->range($this->agent([]), '2026-06-01', '2026-06-14');
        $this->assertSame([], $f->mailboxIds);
        $this->assertSame(0, $this->svc->volume($f)['total_created']);
        $this->assertSame(0, $this->svc->responseTimes($f)['first_reply']['count']);
        $this->assertSame(0, $this->svc->responseTimes($f)['close']['count']);
        $this->assertSame([], $this->svc->busiestCustomers($f));
    }

    public function test_admin_sees_all_and_can_narrow_to_one_mailbox()
    {
        $this->fixture();
        $admin = $this->admin();
        $all = $this->range($admin, '2026-06-01', '2026-06-14');
        $this->assertContains($this->a->id, $all->mailboxIds);
        $this->assertContains($this->b->id, $all->mailboxIds);

        $onlyB = $this->range($admin, '2026-06-01', '2026-06-14', ['mailbox' => $this->b->id]);
        $this->assertSame(3, $this->svc->volume($onlyB)['total_created']);
        $this->assertSame(10.0, $this->svc->responseTimes($onlyB)['first_reply']['median_hours']);
        $this->assertSame('Hidden Client', $this->svc->busiestCustomers($onlyB)[0]['name']);
    }

    public function test_workload_counts_follow_the_mailbox_filter()
    {
        $this->fixture();
        $admin = $this->admin();
        $boss = \App\User::where('role', \App\User::ROLE_ADMIN)->orderBy('id')->get()->first(function ($u) {
            return \DB::table('threads')->where('created_by_user_id', $u->id)->exists();
        });
        $rows = collect($this->svc->workload($this->range($admin, '2026-06-01', '2026-06-14', ['mailbox' => $this->a->id])))->keyBy('user_id');
        $this->assertSame(1, $rows[$boss->id]['replies']);
        $rows = collect($this->svc->workload($this->range($admin, '2026-06-01', '2026-06-14', ['mailbox' => $this->b->id])))->keyBy('user_id');
        $this->assertSame(3, $rows[$boss->id]['replies']);
    }

    public function test_agent_page_and_csv_leak_nothing_from_other_mailbox()
    {
        $this->fixture();
        $agent = $this->agent([$this->a]);
        \Auth::login($agent);
        $q = ['preset' => 'custom', 'from' => '2026-06-01', 'to' => '2026-06-14', 'mailbox' => $this->b->id];

        $html = $this->ctl()->show($this->get($q), 'customers')->render();
        $this->assertStringNotContainsString('Hidden Client', $html);
        $this->assertStringNotContainsString('secret@example.test', $html);
        $this->assertStringNotContainsString('>' . e($this->b->name) . '<', $html); // not in the mailbox selector
        $this->assertStringContainsString('>' . e($this->a->name) . '<', $html);

        $csv = $this->csvBody($this->ctl()->csv($this->get($q), 'customers'));
        $this->assertStringNotContainsString('Hidden', $csv);

        $csv = $this->csvBody($this->ctl()->csv($this->get($q), 'volume'));
        $this->assertStringContainsString("2026-06-02,1,1\r\n", $csv);
        $this->assertStringContainsString("2026-06-03,0,0\r\n", $csv);
    }
}

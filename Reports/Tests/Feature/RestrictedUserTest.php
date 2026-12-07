<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use App\Conversation;
use App\User;
use Modules\Reports\Tests\TestCase;

/**
 * A user with the "User can see only assigned conversations" permission may
 * open only conversations assigned to them or created by them (core's
 * ConversationPolicy::checkIsOnlyAssigned). Reports must not count, name or
 * export anything else, even inside a mailbox the user belongs to.
 */
class RestrictedUserTest extends TestCase
{
    private $mb;
    private $restricted;
    private $other;
    private $hidden;
    private $mine;
    private $created;
    private $hiddenConvs = [];

    private function fixture()
    {
        $this->mb = $this->makeMailbox();
        $this->restricted = $this->agent([$this->mb], 'Rita');
        $this->restricted->addPermission(User::PERM_ONLY_ASSIGNED_TICKETS);
        $this->restricted = $this->restricted->fresh();
        $this->other = $this->agent([$this->mb], 'Otto');

        $this->hidden = \App\Customer::create('secret@example.test', ['first_name' => 'Hidden', 'last_name' => 'Client']);
        $this->mine = $this->makeCustomer();
        $this->created = $this->makeCustomer();

        // Assigned to the restricted user: visible. Replied after 2 h, closed after 4 h.
        $c = $this->conv($this->mb, '2026-06-02 09:00:00', ['customer' => $this->mine, 'user_id' => $this->restricted->id, 'closed_at' => '2026-06-02 13:00:00']);
        $this->reply($c, $this->restricted, '2026-06-02 11:00:00');

        // Created by the restricted user, assigned to someone else: visible (core's policy).
        $c = $this->conv($this->mb, '2026-06-03 09:00:00', ['customer' => $this->created, 'user_id' => $this->other->id]);
        \DB::table('conversations')->where('id', $c)->update(['created_by_user_id' => $this->restricted->id]);
        $this->reply($c, $this->other, '2026-06-03 10:00:00');

        // Same mailbox, assigned to someone else or nobody: hidden from the restricted user.
        foreach ([$this->other->id, null, $this->other->id] as $i => $uid) {
            $c = $this->conv($this->mb, '2026-06-04 09:00:00', ['customer' => $this->hidden, 'user_id' => $uid, 'closed_at' => '2026-06-05 09:00:00']);
            $this->reply($c, $this->other, '2026-06-04 19:00:00');
            $this->hiddenConvs[] = $c;
        }
        $this->hiddenConvs[] = $this->conv($this->mb, '2026-06-06 09:00:00', ['customer' => $this->hidden]); // awaiting reply
    }

    private function rf(array $extra = [])
    {
        return $this->range($this->restricted, '2026-06-01', '2026-06-14', $extra);
    }

    public function test_fixture_matches_core_policy()
    {
        $this->fixture();
        $this->assertTrue($this->restricted->canSeeOnlyAssignedConversations());
        foreach ($this->hiddenConvs as $id) {
            $this->assertFalse($this->restricted->can('view', Conversation::find($id)), "conversation $id");
        }
        $visible = Conversation::where('mailbox_id', $this->mb->id)->whereNotIn('id', $this->hiddenConvs)->get();
        $this->assertCount(2, $visible);
        foreach ($visible as $c) {
            $this->assertTrue($this->restricted->can('view', $c), "conversation {$c->id}");
        }
    }

    public function test_busiest_customers_exclude_conversations_the_user_cannot_open()
    {
        $this->fixture();
        $rows = $this->svc->busiestCustomers($this->rf());
        $this->assertNotContains('Hidden Client', array_column($rows, 'name'));
        $this->assertNotContains('secret@example.test', array_column($rows, 'email'));
        $this->assertEqualsCanonicalizing([$this->mine->id, $this->created->id], array_column($rows, 'customer_id'));
    }

    public function test_volume_and_response_times_cover_only_viewable_conversations()
    {
        $this->fixture();
        $f = $this->rf();
        $v = $this->svc->volume($f);
        $this->assertSame(2, $v['total_created']);
        $this->assertSame(1, $v['total_closed']);

        $r = $this->svc->responseTimes($f);
        $this->assertSame(2, $r['first_reply']['count']);
        $this->assertSame(0, $r['first_reply']['awaiting']);
        $this->assertSame(1.5, $r['first_reply']['median_hours']);   // 2 h and 1 h
        $this->assertSame(1, $r['close']['count']);
        $this->assertSame(4.0, $r['close']['median_hours']);
    }

    public function test_narrowing_to_one_mailbox_keeps_the_restriction()
    {
        $this->fixture();
        $f = $this->rf(['mailbox' => $this->mb->id]);
        $this->assertSame($this->mb->id, $f->mailboxId);
        $this->assertSame(2, $this->svc->volume($f)['total_created']);
        $this->assertNotContains($this->hidden->id, array_column($this->svc->busiestCustomers($f), 'customer_id'));
    }

    public function test_every_counted_conversation_is_one_core_lets_the_user_view()
    {
        $this->fixture();
        // Extra noise: a second restricted user's conversation in the same mailbox.
        $c = $this->conv($this->mb, '2026-06-07 09:00:00', ['customer' => $this->hidden, 'user_id' => $this->agent([$this->mb])->id]);
        $this->hiddenConvs[] = $c;

        $f = $this->rf();
        $expected = Conversation::where('mailbox_id', $this->mb->id)
            ->whereBetween('created_at', [$f->fromDb(), $f->toDb()])
            ->get()
            ->filter(function ($conv) {
                return $this->restricted->can('view', $conv);
            })->count();
        $this->assertSame($expected, $this->svc->volume($f)['total_created']);
    }

    public function test_unrestricted_agent_in_same_mailbox_still_sees_everything()
    {
        $this->fixture();
        $f = $this->range($this->other, '2026-06-01', '2026-06-14');
        $this->assertSame(6, $this->svc->volume($f)['total_created']);
        $this->assertSame('Hidden Client', $this->svc->busiestCustomers($f)[0]['name']);
    }

    public function test_admin_is_never_restricted_even_with_the_permission_flag()
    {
        $this->fixture();
        $admin = $this->admin();
        $admin->addPermission(User::PERM_ONLY_ASSIGNED_TICKETS);
        $f = $this->range($admin->fresh(), '2026-06-01', '2026-06-14', ['mailbox' => $this->mb->id]);
        $this->assertNull($f->onlyAssignedUserId);
        $this->assertSame(6, $this->svc->volume($f)['total_created']);
    }

    public function test_page_and_every_csv_leak_nothing()
    {
        $this->fixture();
        \Auth::login($this->restricted);
        $q = ['preset' => 'custom', 'from' => '2026-06-01', 'to' => '2026-06-14'];

        foreach (['volume', 'response', 'customers'] as $report) {
            $html = $this->ctl()->show($this->get($q), $report)->render();
            $this->assertStringNotContainsString('Hidden Client', $html, $report);
            $this->assertStringNotContainsString('secret@example.test', $html, $report);
        }
        $html = $this->ctl()->show($this->get($q), 'volume')->render();
        $this->assertStringContainsString('only conversations assigned to you or started by you', $html);

        $csv = $this->csvBody($this->ctl()->csv($this->get($q), 'customers'));
        $this->assertStringNotContainsString('Hidden', $csv);
        $this->assertStringNotContainsString('secret@example.test', $csv);
        $this->assertCount(3, explode("\r\n", trim($csv)));

        $csv = $this->csvBody($this->ctl()->csv($this->get($q), 'volume'));
        $this->assertStringContainsString("2026-06-04,0,0\r\n", $csv);
        $this->assertStringContainsString("2026-06-02,1,1\r\n", $csv);

        $csv = $this->csvBody($this->ctl()->csv($this->get($q), 'response'));
        $this->assertStringContainsString("\"Time to first reply, median\",1.5,2\r\n", $csv);
        $this->assertStringContainsString("\"Time to close, median\",4,1\r\n", $csv);
    }
}

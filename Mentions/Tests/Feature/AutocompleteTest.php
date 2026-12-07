<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Tests\Feature;

use App\User;
use Illuminate\Http\Request;
use Modules\Mentions\Http\Controllers\MentionsController;
use Modules\Mentions\Services\MentionService;
use Modules\Mentions\Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AutocompleteTest extends TestCase
{
    private function ask($as, array $params)
    {
        \Auth::login($as);
        $res = $this->app->make(MentionsController::class)->users(Request::create('/mentions/users', 'GET', $params));

        return json_decode($res->getContent(), true)['users'];
    }

    private function names(array $users)
    {
        return array_map(function ($u) {
            return $u['name'];
        }, $users);
    }

    public function test_lists_only_active_users_with_access_and_not_yourself()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        $this->member($box, 'Bea');
        $this->member($this->makeMailbox(), 'Elsewhere');
        $this->makeUser(false, 'Nobox');
        $dis = $this->member($box, 'Dis');
        $dis->status = User::STATUS_DISABLED;
        $dis->save();
        $del = $this->member($box, 'Del');
        $del->status = User::STATUS_DELETED;
        $del->save();
        $c = $this->conv($box);

        $names = $this->names($this->ask($me, ['conversation_id' => $c->id]));

        $this->assertContains('Bea Test', $names);
        foreach (['Me Test', 'Elsewhere Test', 'Nobox Test', 'Dis Test', 'Del Test'] as $absent) {
            $this->assertNotContains($absent, $names);
        }
    }

    public function test_filters_by_first_or_last_name_prefix_case_insensitively()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        $abby = $this->member($box, 'Abigail');
        $abby->last_name = 'Zimmer';
        $abby->save();
        $this->member($box, 'Bob');
        $c = $this->conv($box);

        $this->assertSame(['Abigail Zimmer'], $this->names($this->ask($me, ['conversation_id' => $c->id, 'q' => 'aBi'])));
        $this->assertSame(['Abigail Zimmer'], $this->names($this->ask($me, ['conversation_id' => $c->id, 'q' => 'zim'])));
        $this->assertSame([], $this->ask($me, ['conversation_id' => $c->id, 'q' => 'gail']));
    }

    public function test_returns_no_email_addresses()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        $b = $this->member($box, 'Bea');
        $c = $this->conv($box);

        $users = $this->ask($me, ['conversation_id' => $c->id]);
        $raw = json_encode($users);

        $this->assertStringNotContainsString('@', $raw);
        $this->assertStringNotContainsString($b->email, $raw);
        $this->assertSame(['id', 'name', 'photo'], array_keys($users[0]));
    }

    public function test_result_count_is_limited()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        for ($i = 0; $i < 14; $i++) {
            $this->member($box, 'Many' . $i);
        }
        $c = $this->conv($box);

        $this->assertCount(10, $this->ask($me, ['conversation_id' => $c->id, 'q' => 'many']));

        config(['mentions.autocomplete_limit' => 3]);
        $this->assertCount(3, $this->ask($me, ['conversation_id' => $c->id]));
    }

    public function test_refuses_a_conversation_you_cannot_view()
    {
        $box = $this->makeMailbox();
        $c = $this->conv($box);
        $outsider = $this->member($this->makeMailbox(), 'Out');

        $this->expectException(HttpException::class);
        $this->ask($outsider, ['conversation_id' => $c->id]);
    }

    public function test_refuses_a_mailbox_you_cannot_access()
    {
        $box = $this->makeMailbox();
        $outsider = $this->member($this->makeMailbox(), 'Out');

        $this->expectException(HttpException::class);
        $this->ask($outsider, ['mailbox_id' => $box->id]);
    }

    public function test_needs_a_conversation_or_mailbox()
    {
        $me = $this->makeUser(true);

        $this->expectException(HttpException::class);
        $this->ask($me, ['q' => 'a']);
    }

    public function test_mailbox_scope_is_used_for_a_new_conversation()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        $this->member($box, 'Bea');

        $names = $this->names($this->ask($me, ['conversation_id' => 999999, 'mailbox_id' => $box->id]));

        $this->assertContains('Bea Test', $names);
    }

    public function test_users_who_cannot_view_the_conversation_are_not_offered()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        $limited = $this->member($box, 'Lim');
        $limited->permissions = [User::PERM_ONLY_ASSIGNED_TICKETS => true];
        $limited->save();
        $c = $this->conv($box);

        $this->assertNotContains('Lim Test', $this->names($this->ask($me, ['conversation_id' => $c->id])));

        $c->user_id = $limited->id;
        $c->save();
        $this->assertContains('Lim Test', $this->names($this->ask($me, ['conversation_id' => $c->id])));
    }

    public function test_autocomplete_and_notification_agree_on_who_is_eligible()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        $this->member($box, 'Bea');
        $this->makeUser(true, 'Boss');
        $c = $this->conv($box);

        $offered = array_column($this->ask($me, ['conversation_id' => $c->id]), 'id');
        $eligible = MentionService::eligibleUsers($c)->pluck('id')->reject(function ($id) use ($me) {
            return $id == $me->id;
        })->values()->all();

        sort($offered);
        sort($eligible);
        $this->assertSame($eligible, $offered);
    }

    public function test_profile_row_reflects_the_subscription()
    {
        $u = $this->makeUser();
        $vars = ['person' => '', 'subscriptions' => $u->subscriptions()->select('medium', 'event')->get(), 'mobile_available' => false, 'subscriptions_formname' => 'subscriptions'];
        $html = view('mentions::partials.subscription_row', $vars)->render();
        $this->assertMatchesRegularExpression('/checked="checked"\s*name="subscriptions\[1\]\[\]" value="' . MentionService::EVENT_MENTIONED . '"/', $html);

        \App\Subscription::where('user_id', $u->id)->where('event', MentionService::EVENT_MENTIONED)->delete();
        $vars['subscriptions'] = $u->subscriptions()->select('medium', 'event')->get();
        $html = view('mentions::partials.subscription_row', $vars)->render();
        $this->assertStringNotContainsString('checked', $html);
    }

    public function test_array_valued_query_is_treated_as_empty_not_an_error()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        $this->member($box, 'Bea');
        $c = $this->conv($box);

        $names = $this->names($this->ask($me, ['conversation_id' => $c->id, 'q' => ['a']]));

        $this->assertContains('Bea Test', $names);
    }

    public function test_array_valued_ids_are_ignored()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        $c = $this->conv($box);

        foreach ([['conversation_id' => [$c->id]], ['mailbox_id' => [$box->id]], ['conversation_id' => [$c->id], 'mailbox_id' => [$box->id]]] as $params) {
            try {
                $this->ask($me, $params);
                $this->fail('Expected 404 for ' . json_encode($params));
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
    }

    public function test_non_numeric_ids_are_ignored()
    {
        $box = $this->makeMailbox();
        $me = $this->member($box, 'Me');
        $this->member($box, 'Bea');

        $names = $this->names($this->ask($me, ['conversation_id' => '1abc', 'mailbox_id' => (string) $box->id]));

        $this->assertContains('Bea Test', $names);
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Services\Households;
use Modules\ClientFiles\Tests\TestCase;

class HouseholdTest extends TestCase
{
    private $mb;
    private $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->staff = $this->agent([$this->mb], 'Sue');
    }

    private function ctl()
    {
        return $this->app->make(ClientFilesController::class);
    }

    private function household($name, array $customers)
    {
        $h = Households::create($name, array_shift($customers), $this->staff);
        foreach ($customers as $c) {
            Households::addMember($h, $c, $this->staff);
        }
        return $h;
    }

    private function fileOf($conv)
    {
        return ClientFile::fileFor($conv->id);
    }

    private function json($response)
    {
        return [$response->getStatusCode(), json_decode($response->getContent(), true)];
    }

    // Membership

    public function test_create_and_add_members()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();

        $h = $this->household('Rivera household', [$a, $b]);

        $this->assertSame('Rivera household', Households::ofCustomer($b->id)->name);
        $this->assertSame([$a->id, $b->id], Households::memberIds($h->id));
        $this->assertSame([$b->id, $a->id], Households::relatedCustomerIds($b->id));
        $this->assertSame([$a->id, $b->id], Households::relatedCustomerIds($a->id));
        $lone = $this->makeCustomer();
        $this->assertSame([$lone->id], Households::relatedCustomerIds($lone->id));
    }

    public function test_a_customer_in_another_household_cannot_be_added()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $one = $this->household('One', [$a]);
        $this->household('Two', [$b]);

        try {
            Households::addMember($one, $b, $this->staff);
            $this->fail('Expected a refusal');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('already in the household "Two"', $e->getMessage());
            $this->assertStringContainsString('cannot be merged', $e->getMessage());
        }
        $this->assertSame('Two', Households::ofCustomer($b->id)->name);
        $this->assertSame([$a->id], Households::memberIds($one->id));
    }

    public function test_creating_a_household_for_someone_already_in_one_is_refused()
    {
        $a = $this->makeCustomer();
        $this->household('One', [$a]);

        $this->expectException(\DomainException::class);
        Households::create('Two', $a, $this->staff);
    }

    public function test_adding_a_member_twice_changes_nothing()
    {
        $a = $this->makeCustomer();
        $h = $this->household('One', [$a]);

        $this->assertFalse(Households::addMember($h, $a, $this->staff));
        $this->assertSame([$a->id], Households::memberIds($h->id));
    }

    public function test_the_database_allows_one_household_per_customer()
    {
        $a = $this->makeCustomer();
        $this->household('One', [$a]);
        $two = Households::create('Two', $this->makeCustomer(), $this->staff);

        $this->expectException(\Illuminate\Database\QueryException::class);
        \DB::table('cf_household_members')->insert(['customer_id' => $a->id, 'household_id' => $two->id]);
    }

    public function test_blank_names_are_refused()
    {
        $this->expectException(\DomainException::class);
        Households::create('   ', $this->makeCustomer(), $this->staff);
    }

    // attach()

    public function test_an_email_from_a_member_joins_the_households_open_file()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $first = $this->incoming($this->mb, $a);
        $this->household('Riveras', [$a, $b]);

        $from_b = $this->incoming($this->mb, $b, 'my slips');

        $this->assertSame($this->fileOf($first)->id, $this->fileOf($from_b)->id);
        $this->assertSame(1, ClientFile::whereIn('customer_id', [$a->id, $b->id])->count());
    }

    public function test_the_newest_open_household_file_wins()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $c = $this->makeCustomer();
        $older = $this->incoming($this->mb, $a);
        $newer = $this->incoming($this->mb, $b);
        $this->household('Family', [$a, $b, $c]);

        $from_c = $this->incoming($this->mb, $c);

        $this->assertSame($this->fileOf($newer)->id, $this->fileOf($from_c)->id);
        // Nothing moved automatically.
        $this->assertNotSame($this->fileOf($older)->id, $this->fileOf($newer)->id);
        $this->assertSame([$older->id], $this->fileOf($older)->conversationIds()->map(function ($i) {
            return (int) $i;
        })->all());
    }

    public function test_with_no_open_household_file_the_sender_gets_a_new_file()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $done = $this->fileOf($this->incoming($this->mb, $a));
        FileService::moveStage($done, Stage::where('is_final', 1)->first(), $this->staff);
        $this->household('Family', [$a, $b]);

        $from_b = $this->incoming($this->mb, $b);

        $file = $this->fileOf($from_b);
        $this->assertNotSame($done->id, $file->id);
        $this->assertSame($b->id, (int) $file->customer_id);
    }

    public function test_a_household_file_keeps_its_owner_for_a_new_member_email()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $file = $this->fileOf($this->incoming($this->mb, $a));
        FileService::take($file, $this->staff);
        $this->household('Family', [$a, $b]);

        $from_b = $this->incoming($this->mb, $b);

        $this->assertSame($this->staff->id, $from_b->user_id);
    }

    // Removing, deleting

    public function test_removing_a_member_keeps_files_and_their_next_email_opens_their_own_file()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $h = $this->household('Family', [$a, $b]);
        $shared = $this->fileOf($this->incoming($this->mb, $a));
        $b_conv = $this->incoming($this->mb, $b);
        $this->assertSame($shared->id, $this->fileOf($b_conv)->id);

        Households::removeMember($h, $b->id, $this->staff);

        // b's earlier conversation stays in the shared file.
        $this->assertSame($shared->id, $this->fileOf($b_conv)->id);
        $next = $this->incoming($this->mb, $b, 'later');
        $this->assertNotSame($shared->id, $this->fileOf($next)->id);
        $this->assertSame($b->id, (int) $this->fileOf($next)->customer_id);
        $this->assertContains($b->getFullName(true) . ' left household "Family"', $this->eventTexts($shared));
    }

    public function test_removing_the_primary_customer_leaves_their_file_with_them()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $h = $this->household('Family', [$a, $b]);
        $a_file = $this->fileOf($this->incoming($this->mb, $a));

        Households::removeMember($h, $a->id, $this->staff);

        $this->assertSame($a->id, (int) $a_file->fresh()->customer_id);
        $this->assertNotSame($a_file->id, $this->fileOf($this->incoming($this->mb, $b))->id);
        $this->assertContains($a->getFullName(true) . ' left household "Family"', $this->eventTexts($a_file));
    }

    public function test_deleting_a_household_frees_members_and_keeps_files()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $h = $this->household('Family', [$a, $b]);
        $shared = $this->fileOf($this->incoming($this->mb, $a));
        $b_conv = $this->incoming($this->mb, $b);

        Households::delete($h, $this->staff);

        $this->assertNull(Households::find($h->id));
        $this->assertNull(Households::ofCustomer($a->id));
        $this->assertSame(0, \DB::table('cf_household_members')->where('household_id', $h->id)->count());
        $this->assertSame($shared->id, $this->fileOf($b_conv)->id);
        $this->assertContains('Household "Family" deleted', $this->eventTexts($shared));
        $this->assertNotSame($shared->id, $this->fileOf($this->incoming($this->mb, $b))->id);
    }

    // Core customer merge and delete

    public function test_merge_survivor_outside_households_takes_the_merged_customers_place()
    {
        $a = $this->makeCustomer();
        $dup = $this->makeCustomer();
        $survivor = $this->makeCustomer();
        $h = $this->household('Family', [$a, $dup]);
        $dup_file = $this->fileOf($this->incoming($this->mb, $dup));
        \Auth::login($this->staff);

        $survivor->mergeWith($dup);

        $this->assertNull(\App\Customer::find($dup->id));
        $this->assertSame([$a->id, $survivor->id], Households::memberIds($h->id));
        $this->assertSame($survivor->id, (int) $dup_file->fresh()->customer_id);
        $this->assertSame(0, \DB::table('cf_household_members')->where('customer_id', $dup->id)->count());
    }

    public function test_merge_across_two_households_keeps_the_survivors()
    {
        $dup = $this->makeCustomer();
        $survivor = $this->makeCustomer();
        $other = $this->makeCustomer();
        $mine = $this->household('Mine', [$survivor]);
        $theirs = $this->household('Theirs', [$other, $dup]);
        $their_file = $this->fileOf($this->incoming($this->mb, $other));
        \Auth::login($this->staff);

        $survivor->mergeWith($dup);

        $this->assertSame([$survivor->id], Households::memberIds($mine->id));
        $this->assertSame([$other->id], Households::memberIds($theirs->id));
        $this->assertStringContainsString('stays in household "Mine"; removed from "Theirs"', implode('|', $this->eventTexts($their_file)));
    }

    public function test_merge_within_one_household_leaves_one_row()
    {
        $dup = $this->makeCustomer();
        $survivor = $this->makeCustomer();
        $h = $this->household('Family', [$survivor, $dup]);
        \Auth::login($this->staff);

        $survivor->mergeWith($dup);

        $this->assertSame([$survivor->id], Households::memberIds($h->id));
    }

    public function test_after_a_merge_the_survivors_email_joins_the_merged_customers_file()
    {
        $dup = $this->makeCustomer();
        $survivor = $this->makeCustomer();
        $dup_conv = $this->incoming($this->mb, $dup);
        \Auth::login($this->staff);

        $survivor->mergeWith($dup);
        $next = $this->incoming($this->mb, $survivor, 'after merge');

        $this->assertSame($this->fileOf($dup_conv)->id, $this->fileOf($next)->id);
    }

    public function test_deleting_a_customer_drops_their_membership()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $h = $this->household('Family', [$a, $b]);

        $b->delete();

        $this->assertSame([$a->id], Households::memberIds($h->id));
    }

    // Moving conversations between files

    public function test_picker_lists_household_files_and_move_into_one_is_allowed()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $a_conv = $this->incoming($this->mb, $a);
        $b_conv = $this->incoming($this->mb, $b);
        $a_file = $this->fileOf($a_conv);
        $this->household('Family', [$a, $b]);
        \Auth::login($this->staff);

        $html = ClientFilesController::barHtml($b_conv);
        $this->assertMatchesRegularExpression('/<option value="' . $a_file->id . '"[^>]*>[^<]*\(' . preg_quote(e($a->getFullName(true)), '/') . '\)/', $html);
        $this->assertStringContainsString('cf-household', $html);

        [$code] = $this->json($this->ctl()->moveConversation(Request::create('/', 'POST', ['file_id' => $a_file->id]), $b_conv->id));
        $this->assertSame(200, $code);
        $this->assertSame($a_file->id, $this->fileOf($b_conv)->id);
    }

    public function test_moving_into_a_file_outside_the_household_is_refused()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $stranger_file = $this->fileOf($this->incoming($this->mb, $this->makeCustomer()));
        $b_conv = $this->incoming($this->mb, $b);
        $this->household('Family', [$a, $b]);
        \Auth::login($this->staff);

        try {
            $this->ctl()->moveConversation(Request::create('/', 'POST', ['file_id' => $stranger_file->id]), $b_conv->id);
            $this->fail('Expected 422');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    // Board, search, controller, profile

    public function test_board_cards_show_the_household_name_escaped()
    {
        $a = $this->makeCustomer();
        $file = $this->fileOf($this->incoming($this->mb, $a));
        $this->household('<b>Riveras</b>', [$a]);
        \Auth::login($this->makeUser(true));
        $req = $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');

        $html = $this->ctl()->board($req)->render();

        $this->assertTrue((bool) preg_match('/data-file="' . $file->id . '">(.*?)<\/li>/s', $html, $m));
        $this->assertStringContainsString('&lt;b&gt;Riveras&lt;/b&gt;', $m[1]);
        $this->assertStringNotContainsString('<b>Riveras', $html);
    }

    public function test_search_by_name_or_email_is_limited_and_says_who_is_in_a_household()
    {
        $tag = 'zq' . mt_rand(1000, 9999);
        $made = [];
        for ($i = 0; $i < 12; $i++) {
            $made[] = \App\Customer::create("{$tag}{$i}@example.test", ['first_name' => 'Pat' . $tag, 'last_name' => 'N' . $i]);
        }
        $this->household('Fam', [$made[0]]);

        $by_name = Households::search('Pat' . $tag);
        $by_email = Households::search($tag . '3@example');

        $this->assertCount(10, $by_name);
        $this->assertSame('Fam', $by_name[0]['household']);
        $this->assertCount(1, $by_email);
        $this->assertSame($made[3]->id, $by_email[0]['id']);
        $this->assertSame([], Households::search('P'));
        $this->assertSame([], Households::search('%%'));
    }

    public function test_staff_manage_households_of_customers_they_can_see_over_the_controller()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        // 0.2.1: the user must see a conversation of each customer (see AccessTest).
        $this->incoming($this->mb, $a);
        $this->incoming($this->mb, $b);
        \Auth::login($this->staff);

        [$code, $body] = $this->json($this->ctl()->householdCreate(Request::create('/', 'POST', ['customer_id' => $a->id, 'name' => 'Riveras'])));
        $this->assertSame(200, $code);
        $hid = $body['household_id'];
        $this->json($this->ctl()->householdAdd(Request::create('/', 'POST', ['customer_id' => $b->id]), $hid));
        $this->json($this->ctl()->householdRename(Request::create('/', 'POST', ['name' => 'Rivera family']), $hid));
        $this->assertSame('Rivera family', Households::find($hid)->name);
        $this->assertSame([$a->id, $b->id], Households::memberIds($hid));

        $this->json($this->ctl()->householdRemove($hid, $b->id));
        $this->assertSame([$a->id], Households::memberIds($hid));

        $this->json($this->ctl()->householdDelete($hid));
        $this->assertNull(Households::find($hid));
    }

    public function test_controller_refuses_a_merge_with_a_clear_message()
    {
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $one = $this->household('One', [$a]);
        $this->household('Two', [$b]);
        $this->incoming($this->mb, $b);
        \Auth::login($this->staff);

        [$code, $body] = $this->json($this->ctl()->householdAdd(Request::create('/', 'POST', ['customer_id' => $b->id]), $one->id));

        $this->assertSame(422, $code);
        $this->assertStringContainsString('Households cannot be merged', $body['msg']);
    }

    public function test_profile_section_lists_members_escaped_with_controls_and_a_nonced_script()
    {
        $a = $this->makeCustomer();
        $b = \App\Customer::create('ev' . mt_rand() . '@example.test', ['first_name' => 'Eve', 'last_name' => 'Q']);
        \DB::table('customers')->where('id', $b->id)->update(['first_name' => '<i>Eve</i>']);
        $this->household('Family', [$a, $b]);
        \Auth::login($this->staff);

        ob_start();
        \Eventy::action('customer.profile.extra', $a, '');
        $html = ob_get_clean();

        $this->assertStringContainsString('cf-hh-search', $html);
        $this->assertStringContainsString('&lt;i&gt;Eve&lt;/i&gt;', $html);
        $this->assertStringNotContainsString('<i>Eve</i>', $html);
        $this->assertSame(2, preg_match_all('/class="[^"]*\bcf-hh-remove\b/', $html));
        $this->assertSame(substr_count($html, '<script'), preg_match_all('/<script\s+nonce="[^"]+"/', $html));
    }

    public function test_conversation_sidebar_shows_a_brief_household_line_without_controls()
    {
        $a = $this->makeCustomer();
        $conv = $this->incoming($this->mb, $a);
        $this->household('Family', [$a]);
        \Auth::login($this->staff);

        ob_start();
        \Eventy::action('customer.profile.extra', $a, $conv);
        $html = ob_get_clean();

        $this->assertStringContainsString('cf-household-brief', $html);
        $this->assertStringNotContainsString('cf-hh-search', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_profile_offers_to_create_a_household_when_not_in_one()
    {
        $a = $this->makeCustomer();
        \Auth::login($this->staff);

        ob_start();
        \Eventy::action('customer.profile.extra', $a, '');
        $html = ob_get_clean();

        $this->assertStringContainsString('cf-hh-create', $html);
        $this->assertStringContainsString('value="Test household"', $html);
    }
}

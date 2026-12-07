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

/**
 * Who may see and work on a file. The rule: admins always; anyone else only
 * when they can view every existing conversation in the file (core's own
 * view rule: mailbox access, and for "see only assigned" users the
 * conversation must be assigned to or created by them). A file with no
 * conversations is admin-only.
 */
class AccessTest extends TestCase
{
    private $a;
    private $b;
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeMailbox();
        $this->b = $this->makeMailbox();
        $this->admin = $this->makeUser(true, 'Boss');
    }

    private function ctl()
    {
        return $this->app->make(ClientFilesController::class);
    }

    private function post(array $data = [])
    {
        return Request::create('/', 'POST', $data);
    }

    /** HTTP status of a controller call: the response's, or the abort's. */
    private function code(callable $fn)
    {
        try {
            $r = $fn();
            return $r && method_exists($r, 'getStatusCode') ? $r->getStatusCode() : 200;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $e->getStatusCode();
        }
    }

    private function fileIn($mb, $customer = null, $label = null)
    {
        $conv = $this->incoming($mb, $customer ?: $this->makeCustomer());
        $file = ClientFile::fileFor($conv->id);
        if ($label) {
            $file->label = $label;
            $file->save();
        }
        return [$file, $conv];
    }

    /** One customer's file holding a conversation in mailbox A and one in mailbox B. */
    private function crossFile()
    {
        $cust = $this->makeCustomer();
        [$file, $in_a] = $this->fileIn($this->a, $cust);
        $in_b = $this->incoming($this->b, $cust, 'other box');
        FileService::link($file, $in_b);
        return [$file, $in_a, $in_b->fresh()];
    }

    private function boardFiles($user, array $query = [])
    {
        \Auth::login($user);
        $data = $this->ctl()->board(Request::create('/', 'GET', $query))->getData();
        return [
            $data['files']->pluck('id')->map(function ($i) {
                return (int) $i;
            })->sort()->values()->all(),
            $data['closed']->pluck('id')->map(function ($i) {
                return (int) $i;
            })->sort()->values()->all(),
        ];
    }

    private function ids(array $files)
    {
        $ids = array_map(function ($f) {
            return (int) $f->id;
        }, $files);
        sort($ids);
        return $ids;
    }

    private function sees($user, $conv)
    {
        return $user->can('view', \App\Conversation::find($conv->id));
    }

    // H1: canAccess

    public function test_access_needs_every_conversation_of_the_file()
    {
        [$file] = $this->crossFile();
        $only_a = $this->agent([$this->a]);
        $both = $this->agent([$this->a, $this->b]);

        $this->assertFalse(FileService::canAccess($file, $only_a));
        $this->assertTrue(FileService::canAccess($file, $both));
        $this->assertTrue(FileService::canAccess($file, $this->admin));
    }

    public function test_a_file_with_no_conversations_is_admin_only()
    {
        [$file, $conv] = $this->fileIn($this->a);
        FileService::forgetConversations([$conv->id]);

        $this->assertFalse(FileService::canAccess($file, $this->agent([$this->a])));
        $this->assertTrue(FileService::canAccess($file, $this->admin));
    }

    public function test_a_partial_viewer_gets_403_on_every_file_action()
    {
        [$file] = $this->crossFile();
        \Auth::login($this->agent([$this->a]));
        $item = \Modules\ClientFiles\Services\Checklist::items($file)->first()->id;
        $calls = [
            function () use ($file) { return $this->ctl()->take($file->id); },
            function () use ($file) { return $this->ctl()->release($file->id); },
            function () use ($file) { return $this->ctl()->setStage($this->post(['stage_id' => $this->stage('Complete')->id]), $file->id); },
            function () use ($file) { return $this->ctl()->rename($this->post(['label' => 'x']), $file->id); },
            function () use ($file) { return $this->ctl()->addItem($this->post(['name' => 'x']), $file->id); },
            function () use ($file, $item) { return $this->ctl()->itemStatus($this->post(['status' => 'received']), $file->id, $item); },
            function () use ($file) { return $this->ctl()->waiting($this->post(['on' => '1']), $file->id); },
            function () use ($file) { return $this->ctl()->reminder($file->id); },
        ];
        foreach ($calls as $i => $call) {
            $this->assertSame(403, $this->code($call), 'call ' . $i);
        }
        $this->assertNull($file->fresh()->owner_user_id);
        $this->assertNull($file->fresh()->closed_at);
    }

    // H1: moving a conversation

    public function test_the_review_attack_moving_into_a_victims_file_is_refused()
    {
        // Victim's file: one conversation in mailbox A. The attacker sees only B.
        $victim = $this->makeCustomer();
        [$victim_file, $victim_conv] = $this->fileIn($this->a, $victim);
        $attacker = $this->agent([$this->b], 'Att');
        $own = $this->makeCustomer();
        [$own_file, $own_conv] = $this->fileIn($this->b, $own);
        // Even when the two customers are in one household (made here by an admin).
        $h = Households::create('Shared', $own, $this->admin);
        Households::addMember($h, $victim, $this->admin);
        \Auth::login($attacker);

        $code = $this->code(function () use ($victim_file, $own_conv) {
            return $this->ctl()->moveConversation($this->post(['file_id' => (string) $victim_file->id]), $own_conv->id);
        });

        $this->assertSame(403, $code);
        $this->assertSame($own_file->id, ClientFile::fileFor($own_conv->id)->id);
        $this->assertSame([$victim_conv->id], $victim_file->conversationIds()->map(function ($i) {
            return (int) $i;
        })->all());
        $this->assertSame(403, $this->code(function () use ($victim_file) {
            return $this->ctl()->take($victim_file->id);
        }));
        $this->assertNull($victim_conv->fresh()->user_id);
    }

    public function test_moving_needs_access_to_the_file_the_conversation_leaves()
    {
        [$file, $in_a] = $this->crossFile();
        \Auth::login($this->agent([$this->a]));

        $code = $this->code(function () use ($in_a) {
            return $this->ctl()->moveConversation($this->post(['file_id' => 'new', 'label' => 'mine now']), $in_a->id);
        });

        $this->assertSame(403, $code);
        $this->assertSame($file->id, ClientFile::fileFor($in_a->id)->id);
    }

    public function test_moving_needs_the_user_to_see_the_conversation_even_when_it_has_no_file()
    {
        $hidden = $this->incoming($this->b, $this->makeCustomer());
        \DB::table('cf_file_conversations')->where('conversation_id', $hidden->id)->delete();
        \Auth::login($this->agent([$this->a]));

        $code = $this->code(function () use ($hidden) {
            return $this->ctl()->moveConversation($this->post(['file_id' => 'new', 'label' => 'grab']), $hidden->id);
        });

        $this->assertSame(403, $code);
        $this->assertNull(ClientFile::fileFor($hidden->id));
    }

    public function test_moving_into_an_accessible_household_file_still_works_and_assigns_only_viewable()
    {
        $x = $this->makeCustomer();
        $y = $this->makeCustomer();
        [$x_file] = $this->fileIn($this->a, $x);
        [, $y_conv] = $this->fileIn($this->a, $y);
        $owner = $this->agent([$this->a]);
        FileService::take($x_file, $owner);
        $h = Households::create('Fam', $x, $this->admin);
        Households::addMember($h, $y, $this->admin);
        \Auth::login($this->agent([$this->a]));

        $code = $this->code(function () use ($x_file, $y_conv) {
            return $this->ctl()->moveConversation($this->post(['file_id' => (string) $x_file->id]), $y_conv->id);
        });

        $this->assertSame(200, $code);
        $this->assertSame($x_file->id, ClientFile::fileFor($y_conv->id)->id);
        $this->assertSame($owner->id, $y_conv->fresh()->user_id);
    }

    // H1: households

    public function test_household_changes_need_a_visible_conversation_of_each_customer()
    {
        $user = $this->agent([$this->a]);
        $x = $this->makeCustomer();
        $y = $this->makeCustomer();
        $z = $this->makeCustomer();     // no conversations at all
        $this->incoming($this->a, $x);
        $this->incoming($this->b, $y);
        \Auth::login($user);

        $this->assertSame(403, $this->code(function () use ($y) {
            return $this->ctl()->householdCreate($this->post(['customer_id' => (string) $y->id, 'name' => 'Nope']));
        }));
        $this->assertNull(Households::ofCustomer($y->id));

        $this->assertSame(200, $this->code(function () use ($x) {
            return $this->ctl()->householdCreate($this->post(['customer_id' => (string) $x->id, 'name' => 'Fam']));
        }));
        $h = Households::ofCustomer($x->id);

        foreach ([$y, $z] as $c) {
            $this->assertSame(403, $this->code(function () use ($h, $c) {
                return $this->ctl()->householdAdd($this->post(['customer_id' => (string) $c->id]), $h->id);
            }));
        }
        $this->assertSame([$x->id], Households::memberIds($h->id));

        // An admin may add anyone; the user then cannot remove, rename or delete
        // around a member they cannot see.
        Households::addMember($h, $y, $this->admin);
        $this->assertSame(403, $this->code(function () use ($h, $y) {
            return $this->ctl()->householdRemove($h->id, $y->id);
        }));
        $this->assertSame(403, $this->code(function () use ($h) {
            return $this->ctl()->householdRename($this->post(['name' => 'Renamed']), $h->id);
        }));
        $this->assertSame(403, $this->code(function () use ($h) {
            return $this->ctl()->householdDelete($h->id);
        }));
        $this->assertSame([$x->id, $y->id], Households::memberIds($h->id));
        $this->assertSame('Fam', Households::find($h->id)->name);

        // Once only visible members are left, the user manages it again.
        Households::removeMember($h, $y->id, $this->admin);
        $this->assertSame(200, $this->code(function () use ($h) {
            return $this->ctl()->householdRename($this->post(['name' => 'Renamed']), $h->id);
        }));
        $this->assertSame(200, $this->code(function () use ($h, $x) {
            return $this->ctl()->householdRemove($h->id, $x->id);
        }));
        $this->assertSame(200, $this->code(function () use ($h) {
            return $this->ctl()->householdDelete($h->id);
        }));
        $this->assertNull(Households::find($h->id));
    }

    public function test_admins_manage_any_household()
    {
        $z = $this->makeCustomer();
        $y = $this->makeCustomer();
        $this->incoming($this->b, $y);
        \Auth::login($this->admin);

        $this->assertSame(200, $this->code(function () use ($z) {
            return $this->ctl()->householdCreate($this->post(['customer_id' => (string) $z->id, 'name' => 'Admin made']));
        }));
        $h = Households::ofCustomer($z->id);
        $this->assertSame(200, $this->code(function () use ($h, $y) {
            return $this->ctl()->householdAdd($this->post(['customer_id' => (string) $y->id]), $h->id);
        }));
        $this->assertSame([$z->id, $y->id], Households::memberIds($h->id));
    }

    public function test_a_restricted_user_cannot_add_a_customer_whose_conversations_are_unassigned()
    {
        $r = $this->restricted([$this->a]);
        $mine = $this->makeCustomer();
        $c = $this->incoming($this->a, $mine);
        FileService::assign($c, $r->id);
        $other = $this->makeCustomer();
        $this->incoming($this->a, $other);
        \Auth::login($r);

        $this->assertSame(200, $this->code(function () use ($mine) {
            return $this->ctl()->householdCreate($this->post(['customer_id' => (string) $mine->id, 'name' => 'Mine']));
        }));
        $h = Households::ofCustomer($mine->id);
        $this->assertSame(403, $this->code(function () use ($h, $other) {
            return $this->ctl()->householdAdd($this->post(['customer_id' => (string) $other->id]), $h->id);
        }));
    }

    // H1 (d): assignAll

    public function test_assign_all_skips_and_logs_conversations_the_new_owner_cannot_open()
    {
        [$file, $in_a, $in_b] = $this->crossFile();
        $only_a = $this->agent([$this->a], 'Ann');

        FileService::take($file, $only_a);

        $this->assertSame($only_a->id, $in_a->fresh()->user_id);
        $this->assertNull($in_b->fresh()->user_id);
        $this->assertContains('Conversation #' . $in_b->number . ' not assigned to Ann Test: they cannot open it', $this->eventTexts($file));
    }

    public function test_a_named_owner_without_mailbox_access_gets_the_file_but_no_conversations()
    {
        [$file, $conv] = $this->fileIn($this->a);
        $outsider = $this->agent([$this->b], 'Out');
        $this->mode('Intake', Stage::MODE_NAMED, [], $outsider);

        FileService::moveStage($file, $this->stage('Intake'), $this->admin);

        $this->assertSame($outsider->id, $file->fresh()->owner_user_id);
        $this->assertNull($conv->fresh()->user_id);
        $this->assertStringContainsString('not assigned to Out Test', implode('|', $this->eventTexts($file)));
    }

    // H2: "see only assigned" users

    private function restrictedFile()
    {
        $r = $this->restricted([$this->a], 'Rae');
        $cust = $this->makeCustomer();
        $mine = $this->incoming($this->a, $cust, 'assigned to Rae');
        $other = $this->incoming($this->a, $cust, 'not assigned');
        $file = ClientFile::fileFor($mine->id);
        $this->assertSame($file->id, ClientFile::fileFor($other->id)->id);
        FileService::assign($mine, $r->id);
        $this->assertTrue($this->sees($r, $mine));
        $this->assertFalse($this->sees($r, $other));
        return [$r, $file, $mine, $other];
    }

    public function test_the_review_attack_restricted_take_is_refused()
    {
        [$r, $file, , $other] = $this->restrictedFile();
        \Auth::login($r);

        $this->assertFalse(FileService::canAccess($file, $r));
        $this->assertSame(403, $this->code(function () use ($file) {
            return $this->ctl()->take($file->id);
        }));
        $this->assertNull($other->fresh()->user_id);
        $this->assertFalse($this->sees($r, $other));
    }

    public function test_a_restricted_user_can_work_on_a_file_whose_conversations_are_all_theirs()
    {
        [$r, $file, , $other] = $this->restrictedFile();
        FileService::assign($other, $r->id);
        \Auth::login($r);

        $this->assertTrue(FileService::canAccess($file, $r));
        $this->assertSame(200, $this->code(function () use ($file) {
            return $this->ctl()->take($file->id);
        }));
    }

    public function test_created_by_the_user_counts_like_core()
    {
        $r = $this->restricted([$this->a]);
        [$file, $conv] = $this->fileIn($this->a);
        \DB::table('conversations')->where('id', $conv->id)->update(['created_by_user_id' => $r->id]);

        $this->assertTrue(FileService::canAccess($file, $r));
        [$open] = $this->boardFiles($r);
        $this->assertSame([$file->id], $open);
    }

    public function test_take_never_hands_a_restricted_user_an_unseen_conversation()
    {
        [$r, $file, , $other] = $this->restrictedFile();

        FileService::take($file, $r);

        $this->assertNull($other->fresh()->user_id);
        $this->assertFalse($this->sees($r, $other));
    }

    public function test_a_named_stage_never_hands_a_restricted_user_an_unseen_conversation()
    {
        [$r, $file, , $other] = $this->restrictedFile();
        $this->mode('Prep', Stage::MODE_NAMED, [], $r);

        FileService::moveStage($file, $this->stage('Prep'), $this->admin);

        $this->assertNull($other->fresh()->user_id);
        $this->assertFalse($this->sees($r, $other));
    }

    public function test_rotations_do_not_pick_a_restricted_user_who_cannot_see_the_file()
    {
        foreach ([Stage::MODE_ROUND_ROBIN, Stage::MODE_LEAST_LOADED] as $mode) {
            [$r, $file, , $other] = $this->restrictedFile();
            $this->mode('Prep', $mode, [$r]);

            $moved = FileService::moveStage($file->fresh(), $this->stage('Prep'), $this->admin);

            $this->assertNull($moved->owner_user_id, $mode);
            $this->assertNull($other->fresh()->user_id, $mode);
            $this->assertFalse($this->sees($r, $other), $mode);
        }
    }

    public function test_new_email_never_goes_to_a_restricted_owner()
    {
        $r = $this->restricted([$this->a], 'Rae');
        $cust = $this->makeCustomer();
        [$file, $first] = $this->fileIn($this->a, $cust);
        FileService::assign($first, $r->id);
        FileService::take($file, $r);
        $this->assertSame($r->id, $file->fresh()->owner_user_id);

        $next = $this->incoming($this->a, $cust, 'new email');

        $this->assertSame($file->id, ClientFile::fileFor($next->id)->id);
        $this->assertNull($next->user_id);
        $this->assertFalse($this->sees($r, $next));
        $this->assertStringContainsString('not assigned to Rae Test', implode('|', $this->eventTexts($file)));
    }

    public function test_a_move_never_hands_a_restricted_owner_an_unseen_conversation()
    {
        $r = $this->restricted([$this->a], 'Rae');
        $cust = $this->makeCustomer();
        [$file, $first] = $this->fileIn($this->a, $cust);
        FileService::assign($first, $r->id);
        FileService::take($file, $r);
        $loose = $this->incoming($this->a, $cust, 'loose');
        $new = FileService::openNew($loose, 'other', $this->admin);
        $this->assertNotSame($file->id, $new->id);
        \Auth::login($this->admin);

        $this->ctl()->moveConversation($this->post(['file_id' => (string) $file->id]), $loose->id);

        $this->assertSame($file->id, ClientFile::fileFor($loose->id)->id);
        $this->assertNull($loose->fresh()->user_id);
        $this->assertFalse($this->sees($r, $loose));
    }

    // H3: board

    public function test_board_lists_only_files_the_user_may_access()
    {
        [$fa] = $this->fileIn($this->a);
        [$fb] = $this->fileIn($this->b);
        [$fx] = $this->crossFile();
        [$fe, $ce] = $this->fileIn($this->a);
        FileService::forgetConversations([$ce->id]);
        [$closed_a] = $this->fileIn($this->a);
        [$closed_b] = $this->fileIn($this->b);
        $final = Stage::where('is_final', 1)->first();
        FileService::moveStage($closed_a, $final, $this->admin);
        FileService::moveStage($closed_b, $final, $this->admin);
        $only_a = $this->agent([$this->a]);
        $both = $this->agent([$this->a, $this->b]);

        [$open, $closed] = $this->boardFiles($only_a);
        $this->assertSame([$fa->id], $open);
        $this->assertSame([$closed_a->id], $closed);

        [$open] = $this->boardFiles($both);
        $this->assertSame($this->ids([$fa, $fb, $fx]), $open);

        [$open, $closed] = $this->boardFiles($this->admin);
        foreach ([$fa, $fb, $fx, $fe] as $f) {
            $this->assertContains($f->id, $open);
        }
        $this->assertContains($closed_b->id, $closed);
    }

    public function test_my_files_is_scoped_too()
    {
        $only_a = $this->agent([$this->a]);
        [$fa] = $this->fileIn($this->a);
        [$fb] = $this->fileIn($this->b);
        FileService::take($fa, $only_a);
        // Owner of a file in a mailbox they cannot see (e.g. access removed later).
        \DB::table('cf_files')->where('id', $fb->id)->update(['owner_user_id' => $only_a->id]);

        [$open] = $this->boardFiles($only_a, ['mine' => '1']);

        $this->assertSame([$fa->id], $open);
    }

    public function test_restricted_users_see_only_files_made_of_their_conversations()
    {
        [$r, $mixed] = $this->restrictedFile();
        $cust = $this->makeCustomer();
        [$theirs, $c] = $this->fileIn($this->a, $cust);
        FileService::assign($c, $r->id);
        [$unassigned] = $this->fileIn($this->a);

        [$open] = $this->boardFiles($r);

        $this->assertSame([$theirs->id], $open);
        $this->assertNotContains($mixed->id, $open);
        $this->assertNotContains($unassigned->id, $open);
    }

    public function test_board_html_shows_nothing_of_hidden_files()
    {
        $secret = \App\Customer::create('secret' . mt_rand() . '@example.test', ['first_name' => 'Victor', 'last_name' => 'Hiddenname']);
        [$fb] = $this->fileIn($this->b, $secret, 'Secret label');
        Households::create('Hiddenhouse', $secret, $this->admin);
        $final = Stage::where('is_final', 1)->first();
        $done_cust = \App\Customer::create('done' . mt_rand() . '@example.test', ['first_name' => 'Dora', 'last_name' => 'Donename']);
        [$done] = $this->fileIn($this->b, $done_cust);
        FileService::moveStage($done, $final, $this->admin);
        [$fa] = $this->fileIn($this->a, null, 'Visible label');
        \Auth::login($this->agent([$this->a]));
        $req = $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');

        $html = $this->ctl()->board($req)->render();

        $this->assertStringContainsString('Visible label', $html);
        foreach (['Hiddenname', 'Secret label', 'Hiddenhouse', 'Donename', 'data-file="' . $fb->id . '"'] as $s) {
            $this->assertStringNotContainsString($s, $html);
        }
    }

    public function test_board_and_can_access_agree()
    {
        [$fa] = $this->fileIn($this->a);
        [$fb] = $this->fileIn($this->b);
        [$fx] = $this->crossFile();
        [$fe, $ce] = $this->fileIn($this->a);
        FileService::forgetConversations([$ce->id]);
        [$r, $fm] = $this->restrictedFile();
        [$fr, $cr] = $this->fileIn($this->a);
        FileService::assign($cr, $r->id);
        $files = [$fa, $fb, $fx, $fe, $fm, $fr];
        $users = [$this->agent([$this->a]), $this->agent([$this->b]), $this->agent([$this->a, $this->b]),
            $this->agent([]), $r, $this->restricted([$this->a, $this->b]), $this->admin];

        foreach ($users as $u) {
            [$open] = $this->boardFiles($u);
            foreach ($files as $f) {
                $this->assertSame(FileService::canAccess($f->fresh(), $u), in_array($f->id, $open, true),
                    'user ' . $u->id . ' file ' . $f->id);
            }
        }
    }

    public function test_board_queries_do_not_grow_with_the_number_of_files()
    {
        $user = $this->agent([$this->a]);
        $count = function () use ($user) {
            \Auth::login($user);
            \DB::enableQueryLog();
            \DB::flushQueryLog();
            $this->ctl()->board(Request::create('/', 'GET'));
            $n = count(\DB::getQueryLog());
            \DB::disableQueryLog();
            return $n;
        };
        for ($i = 0; $i < 3; $i++) {
            $this->fileIn($this->a);
        }
        $few = $count();
        for ($i = 0; $i < 12; $i++) {
            $this->fileIn($i % 2 ? $this->a : $this->b);
        }

        $this->assertSame($few, $count());
    }

    // L4: customer page and bar picker

    public function test_customer_page_lists_only_accessible_files()
    {
        $cust = $this->makeCustomer();
        [$fa] = $this->fileIn($this->a, $cust, 'Label in A');
        FileService::moveStage($fa, Stage::where('is_final', 1)->first(), $this->admin);
        $in_b = $this->incoming($this->b, $cust, 'b');
        $fb = FileService::openNew($in_b, 'Label in B', $this->admin);
        \Auth::login($this->agent([$this->a]));

        ob_start();
        \Eventy::action('customer.profile.extra', $cust, '');
        $html = ob_get_clean();

        $this->assertStringContainsString('Label in A', $html);
        $this->assertStringNotContainsString('Label in B', $html);
        $this->assertNotNull($fb);
    }

    public function test_bar_picker_lists_only_accessible_files()
    {
        $cust = $this->makeCustomer();
        [$old, $old_conv] = $this->fileIn($this->a, $cust, 'Old A file');
        FileService::moveStage($old, Stage::where('is_final', 1)->first(), $this->admin);
        [$fa, $conv] = $this->fileIn($this->a, $cust, 'Current A file');
        $in_b = $this->incoming($this->b, $cust, 'b');
        FileService::openNew($in_b, 'Hidden B file', $this->admin);
        \Auth::login($this->agent([$this->a]));

        $html = ClientFilesController::barHtml($conv);

        $this->assertStringContainsString('Old A file', $html);
        $this->assertStringContainsString('Current A file', $html);
        $this->assertStringNotContainsString('Hidden B file', $html);
    }

    public function test_bar_of_a_file_the_user_cannot_access_shows_no_file_details()
    {
        [$file, $in_a] = $this->crossFile();
        $file->label = 'Cross label';
        $file->save();
        \Modules\ClientFiles\Services\Checklist::add($file, 'Secret item', $this->admin);
        \Auth::login($this->agent([$this->a]));

        $html = ClientFilesController::barHtml($in_a);

        $this->assertStringNotContainsString('Cross label', $html);
        $this->assertStringNotContainsString('Secret item', $html);
        $this->assertStringNotContainsString('cf-take', $html);
        $this->assertStringContainsString('cannot open', $html);
    }

    // M1: new email

    public function test_new_email_is_not_assigned_to_an_owner_who_cannot_open_it()
    {
        $cust = $this->makeCustomer();
        [$file] = $this->fileIn($this->a, $cust);
        $outsider = $this->agent([$this->b], 'Out');
        \DB::table('cf_files')->where('id', $file->id)->update(['owner_user_id' => $outsider->id]);

        $next = $this->incoming($this->a, $cust, 'more');

        $this->assertSame($file->id, ClientFile::fileFor($next->id)->id);
        $this->assertNull($next->user_id);
        $unassigned = $this->a->folders()->where('type', \App\Folder::TYPE_UNASSIGNED)->first();
        $this->assertSame($unassigned->id, (int) $next->folder_id);
        $this->assertStringContainsString('not assigned to Out Test', implode('|', $this->eventTexts($file)));
    }

    public function test_a_new_file_at_a_named_first_stage_is_not_assigned_without_access()
    {
        $outsider = $this->agent([$this->b], 'Out');
        $this->mode('Engagement requested', Stage::MODE_NAMED, [], $outsider);

        $conv = $this->incoming($this->a, $this->makeCustomer());

        $this->assertNull($conv->user_id);
    }

    public function test_household_email_to_another_mailbox_opens_a_new_file()
    {
        $x = $this->makeCustomer();
        $y = $this->makeCustomer();
        [$x_file] = $this->fileIn($this->a, $x);
        $h = Households::create('Fam', $x, $this->admin);
        Households::addMember($h, $y, $this->admin);

        $to_b = $this->incoming($this->b, $y, 'to the other mailbox');
        $to_a = $this->incoming($this->a, $y, 'to the same mailbox');

        $this->assertNotSame($x_file->id, ClientFile::fileFor($to_b->id)->id);
        $this->assertSame($y->id, (int) ClientFile::fileFor($to_b->id)->customer_id);
        $this->assertSame($x_file->id, ClientFile::fileFor($to_a->id)->id);
    }

    public function test_one_customer_writing_to_two_mailboxes_gets_a_file_in_each()
    {
        $cust = $this->makeCustomer();
        [$fa] = $this->fileIn($this->a, $cust);

        $in_b = $this->incoming($this->b, $cust, 'b');
        $again_a = $this->incoming($this->a, $cust, 'a again');

        $this->assertNotSame($fa->id, ClientFile::fileFor($in_b->id)->id);
        $this->assertSame($fa->id, ClientFile::fileFor($again_a->id)->id);
    }

    public function test_an_open_file_with_no_conversations_is_not_reused()
    {
        $cust = $this->makeCustomer();
        [$empty, $gone] = $this->fileIn($this->a, $cust);
        FileService::forgetConversations([$gone->id]);

        $next = $this->incoming($this->a, $cust, 'after delete');

        $this->assertNotSame($empty->id, ClientFile::fileFor($next->id)->id);
    }

    // L5: labels

    public function test_new_file_labels_are_capped_at_150()
    {
        [, $conv] = $this->fileIn($this->a);
        \Auth::login($this->admin);
        $long = str_repeat('é', 400);
        // Strict SQL mode, as on many production servers: an over-long value is an error, not a silent cut.
        $mode = \DB::selectOne('select @@SESSION.sql_mode as m')->m;
        \DB::statement("set session sql_mode = 'STRICT_ALL_TABLES'");
        try {
            $this->ctl()->moveConversation($this->post(['file_id' => 'new', 'label' => $long]), $conv->id);
            $direct = FileService::openNew($conv->fresh(), $long, $this->admin);
        } finally {
            \DB::statement('set session sql_mode = ?', [$mode]);
        }

        $this->assertSame(150, mb_strlen(ClientFile::find($direct->id)->label));
        $this->assertSame(150, mb_strlen(ClientFile::where('id', '<', $direct->id)->orderBy('id', 'desc')->first()->label));
    }

    // L8: migrations

    public function test_the_first_two_migrations_can_run_again()
    {
        $stages = \DB::table('cf_stages')->count();

        (new \CreateClientFilesTables())->up();
        (new \AddStageChangedAt())->up();

        $this->assertSame($stages, \DB::table('cf_stages')->count());
        $this->assertTrue(\Schema::hasColumn('cf_files', 'stage_changed_at'));
    }
}

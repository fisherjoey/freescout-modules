<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Services\Checklist;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Tests\TestCase;

class ChecklistTest extends TestCase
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

    private function newFile($customer = null)
    {
        $c = $this->incoming($this->mb, $customer ?: $this->makeCustomer());
        return ClientFile::fileFor($c->id);
    }

    private function names($file)
    {
        return Checklist::items($file)->pluck('name')->all();
    }

    private function statusOf($file, $name)
    {
        return Checklist::items($file)->firstWhere('name', $name)->status;
    }

    private function itemId($file, $name)
    {
        return Checklist::items($file)->firstWhere('name', $name)->id;
    }

    private function json($response)
    {
        return [$response->getStatusCode(), json_decode($response->getContent(), true)];
    }

    // Defaults

    public function test_a_new_file_gets_a_copy_of_the_defaults_all_outstanding()
    {
        $file = $this->newFile();

        $this->assertSame(['T4 slips', 'T5 / investment slips', 'Receipts', "Last year's return"], $this->names($file));
        $this->assertSame(['outstanding'], Checklist::items($file)->pluck('status')->unique()->values()->all());
    }

    public function test_a_file_opened_by_hand_also_gets_the_defaults()
    {
        $conv = $this->incoming($this->mb, $this->makeCustomer());

        $new = FileService::openNew($conv, '2026 T2', $this->staff);

        $this->assertCount(4, Checklist::items($new));
    }

    public function test_changing_defaults_only_affects_new_files()
    {
        $old = $this->newFile();
        Checklist::saveDefaults(['Receipts', 'Pension slips']);

        $new = $this->newFile();

        $this->assertCount(4, Checklist::items($old));
        $this->assertSame(['Receipts', 'Pension slips'], $this->names($new));
    }

    public function test_existing_files_with_no_items_are_not_backfilled()
    {
        $file = $this->newFile();
        \DB::table('cf_file_items')->where('file_id', $file->id)->delete();

        $this->incoming($this->mb, $file->customer, 'more');

        $this->assertCount(0, Checklist::items($file));
    }

    public function test_saving_defaults_trims_and_drops_blanks_and_duplicates()
    {
        $saved = Checklist::saveDefaults(['  T4 slips ', '', 'Receipts', 'T4 slips', '   ']);

        $this->assertSame(['T4 slips', 'Receipts'], $saved);
        $this->assertSame(['T4 slips', 'Receipts'], Checklist::defaults()->pluck('name')->all());
    }

    public function test_defaults_page_and_save_are_admin_only()
    {
        \Auth::login($this->staff);
        foreach ([function () {
            $this->ctl()->checklistDefaults();
        }, function () {
            $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['names' => 'x']));
        }] as $call) {
            try {
                $call();
                $this->fail('Expected 403');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertCount(4, Checklist::defaults());
    }

    public function test_admin_saves_defaults_from_lines_and_the_page_shows_them_escaped()
    {
        \Auth::login($this->makeUser(true));
        $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['names' => "Receipts\r\n<b>Medical</b>\nDonations"]));
        $this->bindRequest(Request::create('/client-files/checklist', 'GET'), 'clientfiles.checklist');

        $html = $this->ctl()->checklistDefaults()->render();

        $this->assertSame(['Receipts', '<b>Medical</b>', 'Donations'], Checklist::defaults()->pluck('name')->all());
        $this->assertStringContainsString('&lt;b&gt;Medical&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Medical', $html);
    }

    // Items

    public function test_staff_add_set_and_remove_items_and_each_is_logged()
    {
        $file = $this->newFile();
        \Auth::login($this->staff);

        $this->ctl()->addItem(Request::create('/', 'POST', ['name' => 'RRSP receipt']), $file->id);
        $id = $this->itemId($file, 'RRSP receipt');
        $this->ctl()->itemStatus(Request::create('/', 'POST', ['status' => 'received']), $file->id, $id);
        $this->ctl()->itemStatus(Request::create('/', 'POST', ['status' => 'not_needed']), $file->id, $this->itemId($file, 'Receipts'));
        $this->ctl()->removeItem($file->id, $this->itemId($file, 'T4 slips'));

        $this->assertSame('received', $this->statusOf($file, 'RRSP receipt'));
        $this->assertSame('not_needed', $this->statusOf($file, 'Receipts'));
        $this->assertNotContains('T4 slips', $this->names($file));
        $texts = $this->eventTexts($file);
        $this->assertContains('Checklist: added "RRSP receipt"', $texts);
        $this->assertContains('Checklist: "RRSP receipt" received', $texts);
        $this->assertContains('Checklist: "Receipts" not needed', $texts);
        $this->assertContains('Checklist: removed "T4 slips"', $texts);
        $this->assertSame($this->staff->id, (int) \DB::table('cf_events')->where('file_id', $file->id)->orderBy('id', 'desc')->value('user_id'));
    }

    public function test_setting_a_status_records_who_and_when()
    {
        $file = $this->newFile();
        $id = $this->itemId($file, 'Receipts');

        Checklist::setStatus($file, $id, Checklist::RECEIVED, $this->staff);

        $row = \DB::table('cf_file_items')->find($id);
        $this->assertSame($this->staff->id, (int) $row->status_user_id);
        $this->assertNotNull($row->status_at);
    }

    public function test_setting_the_same_status_again_logs_nothing()
    {
        $file = $this->newFile();
        $id = $this->itemId($file, 'Receipts');
        Checklist::setStatus($file, $id, Checklist::RECEIVED, $this->staff);
        $before = count($this->eventTexts($file));

        $this->assertFalse(Checklist::setStatus($file, $id, Checklist::RECEIVED, $this->staff));
        $this->assertCount($before, $this->eventTexts($file));
    }

    public function test_bad_input_is_a_422_with_a_message()
    {
        $file = $this->newFile();
        \Auth::login($this->staff);

        [$code, $body] = $this->json($this->ctl()->addItem(Request::create('/', 'POST', ['name' => '   ']), $file->id));
        $this->assertSame(422, $code);
        $this->assertSame('Give the item a name.', $body['msg']);

        [$code] = $this->json($this->ctl()->itemStatus(Request::create('/', 'POST', ['status' => 'lost']), $file->id, $this->itemId($file, 'Receipts')));
        $this->assertSame(422, $code);
        $this->assertSame('outstanding', $this->statusOf($file, 'Receipts'));
    }

    public function test_an_item_of_another_file_cannot_be_touched_through_this_file()
    {
        $mine = $this->newFile();
        $other = $this->newFile();
        \Auth::login($this->staff);

        try {
            $this->ctl()->removeItem($mine->id, $this->itemId($other, 'Receipts'));
            $this->fail('Expected 404');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertContains('Receipts', $this->names($other));
    }

    public function test_users_who_cannot_see_the_file_get_403_everywhere()
    {
        $file = $this->newFile();
        $outsider = $this->agent([$this->makeMailbox()]);
        \Auth::login($outsider);
        $id = $this->itemId($file, 'Receipts');
        $calls = [
            function () use ($file) { $this->ctl()->addItem(Request::create('/', 'POST', ['name' => 'x']), $file->id); },
            function () use ($file, $id) { $this->ctl()->itemStatus(Request::create('/', 'POST', ['status' => 'received']), $file->id, $id); },
            function () use ($file, $id) { $this->ctl()->removeItem($file->id, $id); },
            function () use ($file) { $this->ctl()->waiting(Request::create('/', 'POST', ['on' => 1]), $file->id); },
            function () use ($file) { $this->ctl()->reminder($file->id); },
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('Expected 403');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertCount(4, Checklist::items($file));
        $this->assertNull($file->fresh()->waiting_since);
        $this->assertSame('outstanding', $this->statusOf($file, 'Receipts'));
    }

    // Waiting on client

    public function test_waiting_on_client_sets_the_date_and_clearing_logs_the_wait()
    {
        $file = $this->newFile();
        \Auth::login($this->staff);

        $this->ctl()->waiting(Request::create('/', 'POST', ['on' => 1]), $file->id);
        $this->assertNotNull($file->fresh()->waiting_since);
        $this->assertContains('Waiting on client', $this->eventTexts($file));

        \DB::table('cf_files')->where('id', $file->id)->update(['waiting_since' => now()->subDays(3)->subHour()]);
        $since = now()->subDays(3)->subHour()->format('M j');
        $this->ctl()->waiting(Request::create('/', 'POST', ['on' => 0]), $file->id);

        $this->assertNull($file->fresh()->waiting_since);
        $this->assertContains('No longer waiting on client (waited 3 days, since ' . $since . ')', $this->eventTexts($file));
    }

    public function test_flagging_waiting_twice_keeps_the_first_date()
    {
        $file = $this->newFile();
        Checklist::setWaiting($file, true, $this->staff);
        \DB::table('cf_files')->where('id', $file->id)->update(['waiting_since' => now()->subDays(5)]);

        $this->assertFalse(Checklist::setWaiting($file->fresh(), true, $this->staff));
        $this->assertSame(5, $file->fresh()->daysWaiting());
    }

    // Board and bar

    public function test_board_card_shows_waiting_days_and_outstanding_count()
    {
        $file = $this->newFile();
        Checklist::setStatus($file, $this->itemId($file, 'Receipts'), Checklist::RECEIVED, $this->staff);
        Checklist::setStatus($file, $this->itemId($file, 'T4 slips'), Checklist::NOT_NEEDED, $this->staff);
        \DB::table('cf_files')->where('id', $file->id)->update(['waiting_since' => now()->subDays(4)]);
        \Auth::login($this->makeUser(true));
        $req = $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');

        $html = $this->ctl()->board($req)->render();

        $card = $this->card($html, $file->id);
        $this->assertStringContainsString('Waiting 4 days', $card);
        $this->assertStringContainsString('2 outstanding', $card);
    }

    public function test_board_card_without_items_or_waiting_shows_neither()
    {
        $file = $this->newFile();
        \DB::table('cf_file_items')->where('file_id', $file->id)->delete();
        \Auth::login($this->makeUser(true));
        $req = $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');

        $card = $this->card($this->ctl()->board($req)->render(), $file->id);

        $this->assertStringNotContainsString('outstanding', $card);
        $this->assertStringNotContainsString('aiting', $card);
    }

    private function card($html, $file_id)
    {
        $this->assertTrue((bool) preg_match('/<li class="list-group-item cf-card" data-file="' . $file_id . '">(.*?)<\/li>/s', $html, $m));
        return $m[1];
    }

    private function bar($conv)
    {
        return ClientFilesController::barHtml($conv);
    }

    public function test_bar_checklist_is_collapsed_compact_and_escaped()
    {
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        $file = ClientFile::fileFor($conv->id);
        Checklist::add($file, '<img src=x onerror=alert(1)>', $this->staff);
        \Auth::login($this->staff);

        $html = $this->bar($conv);

        $this->assertMatchesRegularExpression('/<details class="cf-checklist"[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<details[^>]*\sopen/', $html);
        $this->assertStringContainsString('5 outstanding', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        // The item rows live inside the collapsed <details>, not in the bar's first row.
        $this->assertLessThan(strpos($html, 'class="cf-items"'), strpos($html, '<summary'));
        $this->assertSame(substr_count($html, '<script'), preg_match_all('/<script\s+nonce="[^"]+"/', $html));
    }

    public function test_bar_shows_waiting_and_disables_reminder_when_nothing_is_outstanding()
    {
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        $file = ClientFile::fileFor($conv->id);
        foreach (Checklist::items($file) as $it) {
            Checklist::setStatus($file, $it->id, Checklist::RECEIVED, $this->staff);
        }
        \DB::table('cf_files')->where('id', $file->id)->update(['waiting_since' => now()->subDays(1)]);
        \Auth::login($this->staff);

        $html = $this->bar($conv);

        $this->assertStringContainsString('Waiting on client 1 day', $html);
        $this->assertMatchesRegularExpression('/class="btn btn-default btn-sm cf-reminder"\s+disabled/', $html);
        $this->assertStringContainsString('Stop waiting on client', $html);
    }

    // Reminder

    /** Runs $fn with an in-memory mailer; returns [result, sent messages, new jobs]. */
    private function capture(callable $fn)
    {
        $transport = new \Illuminate\Mail\Transport\ArrayTransport();
        $mailer = new \Illuminate\Mail\Mailer(app('view'), new \Swift_Mailer($transport), app('events'));
        $keep = function () use ($mailer) {
            \Mail::swap($mailer);
        };
        $keep();
        \Eventy::addAction('mail.reapply_mail_config', $keep, 1, 0);
        $jobs = \DB::table('jobs')->count();
        $logs = \DB::table('send_logs')->count();
        try {
            $result = $fn();
        } finally {
            \Eventy::removeAction('mail.reapply_mail_config', $keep, 1);
            \App\Misc\Mail::$last_mail_config_hash = '';
            \Mail::clearResolvedInstance('mailer');
        }
        return [$result, count($transport->messages()), \DB::table('jobs')->count() - $jobs, \DB::table('send_logs')->count() - $logs];
    }

    public function test_reminder_is_a_draft_reply_listing_only_outstanding_items()
    {
        $cust = $this->makeCustomer();
        $conv = $this->incoming($this->mb, $cust);
        $file = ClientFile::fileFor($conv->id);
        Checklist::setStatus($file, $this->itemId($file, 'Receipts'), Checklist::RECEIVED, $this->staff);
        Checklist::setStatus($file, $this->itemId($file, 'T4 slips'), Checklist::NOT_NEEDED, $this->staff);
        \Auth::login($this->staff);

        [$code, $body] = $this->json($this->ctl()->reminder($file->id));

        $this->assertSame(200, $code);
        $this->assertSame('draft', $body['status']);
        $thread = \App\Thread::find($body['thread_id']);
        $this->assertSame(\App\Thread::STATE_DRAFT, (int) $thread->state);
        $this->assertSame(\App\Thread::TYPE_MESSAGE, (int) $thread->type);
        $this->assertSame($conv->id, (int) $thread->conversation_id);
        $this->assertSame($this->staff->id, (int) $thread->created_by_user_id);
        $this->assertStringContainsString('<p>Hi ' . $cust->first_name . ',</p>', $thread->body);
        $this->assertStringContainsString('<li>T5 / investment slips</li>', $thread->body);
        $this->assertStringContainsString("<li>Last year&#039;s return</li>", $thread->body);
        $this->assertStringNotContainsString('Receipts', $thread->body);
        $this->assertStringNotContainsString('T4 slips', $thread->body);
        $this->assertSame([$cust->getMainEmail()], $thread->getToArray());
        $drafts = $this->mb->folders()->where('type', \App\Folder::TYPE_DRAFTS)->first();
        $this->assertTrue(\DB::table('conversation_folder')->where('folder_id', $drafts->id)->where('conversation_id', $conv->id)->exists());
        $this->assertContains('Reminder drafted on conversation #' . $conv->number . ' (not sent)', $this->eventTexts($file));
    }

    public function test_reminder_never_sends_anything()
    {
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        $file = ClientFile::fileFor($conv->id);
        $published = \App\Thread::where('conversation_id', $conv->id)->where('state', \App\Thread::STATE_PUBLISHED)->count();
        \Auth::login($this->staff);

        [, $sent, $jobs, $logs] = $this->capture(function () use ($file) {
            return $this->ctl()->reminder($file->id);
        });

        $this->assertSame(0, $sent);
        $this->assertSame(0, $jobs);
        $this->assertSame(0, $logs);
        $this->assertSame($published, \App\Thread::where('conversation_id', $conv->id)->where('state', \App\Thread::STATE_PUBLISHED)->count());
        $this->assertSame(\App\Conversation::STATUS_ACTIVE, (int) $conv->fresh()->status);
    }

    public function test_reminder_escapes_the_name_and_items()
    {
        $cust = $this->makeCustomer();
        // Core strips tags on input; data from imports or the API may not be clean.
        \DB::table('customers')->where('id', $cust->id)->update(['first_name' => '<script>x</script>']);
        $cust = \App\Customer::find($cust->id);
        $conv = $this->incoming($this->mb, $cust);
        $file = ClientFile::fileFor($conv->id);
        Checklist::add($file, 'Slips & <b>stuff</b>', $this->staff);

        $r = Checklist::draftReminder($file, $this->staff);

        $body = $r['thread']->body;
        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringNotContainsString('<b>', $body);
        $this->assertStringContainsString('Hi &lt;script&gt;x&lt;/script&gt;,', $body);
        $this->assertStringContainsString('<li>Slips &amp; &lt;b&gt;stuff&lt;/b&gt;</li>', $body);
    }

    public function test_reminder_without_a_first_name_says_hello()
    {
        $cust = \App\Customer::create('noname' . uniqid() . '@example.test', []);
        $file = ClientFile::fileFor($this->incoming($this->mb, $cust)->id);

        $r = Checklist::draftReminder($file, $this->staff);

        $this->assertStringStartsWith('<p>Hello,</p>', $r['thread']->body);
    }

    public function test_reminder_goes_on_the_newest_conversation()
    {
        $cust = $this->makeCustomer();
        $this->incoming($this->mb, $cust, 'first');
        $newest = $this->incoming($this->mb, $cust, 'second');

        $r = Checklist::draftReminder(ClientFile::fileFor($newest->id), $this->staff);

        $this->assertSame($newest->id, $r['conversation']->id);
    }

    public function test_reminder_with_nothing_outstanding_is_refused()
    {
        $file = $this->newFile();
        \DB::table('cf_file_items')->where('file_id', $file->id)->update(['status' => 'received']);
        \Auth::login($this->staff);

        [$code, $body] = $this->json($this->ctl()->reminder($file->id));

        $this->assertSame(422, $code);
        $this->assertSame('Nothing is outstanding on this file.', $body['msg']);
        $this->assertSame(0, \App\Thread::where('state', \App\Thread::STATE_DRAFT)->whereIn('conversation_id', $file->conversationIds())->count());
    }

    public function test_reminder_falls_back_to_text_when_there_is_no_conversation()
    {
        $cust = $this->makeCustomer();
        $conv = $this->incoming($this->mb, $cust);
        $file = ClientFile::fileFor($conv->id);
        FileService::forgetConversations([$conv->id]);
        \Auth::login($this->makeUser(true));

        [$code, $body] = $this->json($this->ctl()->reminder($file->id));

        $this->assertSame(200, $code);
        $this->assertSame('text', $body['status']);
        $this->assertStringStartsWith('Hi ' . $cust->first_name . ",\n", $body['text']);
        $this->assertStringContainsString("- Last year's return", $body['text']);
        $this->assertSame(0, \App\Thread::where('conversation_id', $conv->id)->where('state', \App\Thread::STATE_DRAFT)->count());
    }
}

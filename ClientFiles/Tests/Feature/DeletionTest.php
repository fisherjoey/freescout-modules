<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Tests\TestCase;

/** Conversations deleted forever, and link rows left dangling by older deletes. */
class DeletionTest extends TestCase
{
    private function links($file)
    {
        return \DB::table('cf_file_conversations')->where('file_id', $file->id)->pluck('conversation_id')->map(function ($id) {
            return (int) $id;
        })->all();
    }

    private function boardHtml()
    {
        \Auth::login($this->makeUser(true));
        $req = $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');
        return $this->app->make(ClientFilesController::class)->board($req)->render();
    }

    private function card($html, $file_id)
    {
        $this->assertTrue((bool) preg_match('/<li class="list-group-item cf-card" data-file="' . $file_id . '">(.*?)<\/li>/s', $html, $m));
        return $m[1];
    }

    public function test_delete_forever_through_core_removes_the_link_and_logs_it()
    {
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $keep = $this->incoming($mb, $cust, 'keep');
        $gone = $this->incoming($mb, $cust, 'gone');
        $file = ClientFile::fileFor($keep->id);
        // Read the number as stored now: other modules may renumber after creation.
        $number = \DB::table('conversations')->where('id', $gone->id)->value('number');

        \App\Conversation::deleteConversationsForever([$gone->id]);

        $this->assertNull(\App\Conversation::find($gone->id));
        $this->assertSame([$keep->id], $this->links($file));
        $this->assertContains('Conversation #' . $number . ' deleted forever', $this->eventTexts($file));
        $this->assertNull($file->fresh()->closed_at);
    }

    public function test_deleting_the_last_conversation_leaves_an_open_empty_file()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);

        \App\Conversation::deleteConversationsForever([$c->id]);

        $this->assertNotNull(ClientFile::find($file->id));
        $this->assertSame([], $this->links($file));
        $this->assertCount(0, $file->conversationIds());
    }

    public function test_deleting_a_conversation_model_removes_its_link()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);

        $c->delete();

        $this->assertSame([], $this->links($file));
    }

    public function test_moving_to_trash_keeps_the_link()
    {
        $user = $this->makeUser(true);
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);

        // Trash is reversible; only deleting forever drops the link.
        \Eventy::action('conversation.deleted', $c, $user);

        $this->assertSame([$c->id], $this->links($file));
    }

    public function test_board_shows_an_empty_file_without_a_link()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);
        \App\Conversation::deleteConversationsForever([$c->id]);

        $card = $this->card($this->boardHtml(), $file->id);

        $this->assertStringContainsString('0 conversations', $card);
        $this->assertStringNotContainsString('<a href', $card);
        $this->assertStringContainsString('No conversations left in this file', $card);
    }

    public function test_dangling_link_rows_are_ignored_by_board_bar_and_assignment()
    {
        $mb = $this->makeMailbox();
        $c = $this->incoming($mb, $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);
        $ghost = (int) \DB::table('conversations')->max('id') + 1000;
        \DB::table('cf_file_conversations')->insert(['conversation_id' => $ghost, 'file_id' => $file->id]);

        $card = $this->card($this->boardHtml(), $file->id);
        $this->assertStringContainsString('1 conversation<', $card);
        $this->assertStringContainsString('/conversation/' . $c->id, $card);
        $this->assertStringNotContainsString((string) $ghost, $card);

        $this->assertSame([$c->id], $file->conversationIds()->map(function ($i) {
            return (int) $i;
        })->all());
        $this->assertStringContainsString('1 conversation<', ClientFilesController::barHtml($c));

        $a = $this->agent([$mb]);
        $this->mode('Prep', Stage::MODE_ROUND_ROBIN, [$a]);
        FileService::moveStage($file, $this->stage('Prep'), $this->makeUser(true));
        $this->assertSame($a->id, $file->fresh()->owner_user_id);
    }

    public function test_a_file_with_only_dangling_rows_shows_no_link_and_only_admins_may_work_on_it()
    {
        $mb = $this->makeMailbox();
        $c = $this->incoming($mb, $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);
        $staff = $this->agent([$mb]);
        // Simulate an old delete that bypassed the hooks.
        \DB::table('cf_file_conversations')->where('file_id', $file->id)->update(['conversation_id' => (int) \DB::table('conversations')->max('id') + 500]);

        $this->assertStringNotContainsString('<a href', $this->card($this->boardHtml(), $file->id));
        $this->assertFalse(FileService::canAccess($file, $staff));
        $this->assertTrue(FileService::canAccess($file, $this->makeUser(true)));
    }

    public function test_forgetting_unknown_or_empty_ids_is_harmless()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);

        FileService::forgetConversations([]);
        FileService::forgetConversations([0, 99999999]);

        $this->assertSame([$c->id], $this->links($file));
        $this->assertCount(1, $this->eventTexts($file));
    }
}

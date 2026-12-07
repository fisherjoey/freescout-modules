<?php

namespace Modules\ClientFiles\Tests\Feature;

use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Tests\TestCase;

class AssignmentTest extends TestCase
{
    private $mb;
    private $cust;
    private $conv;
    private $file;
    private $actor;

    private function setup_file()
    {
        $this->mb = $this->makeMailbox();
        $this->cust = $this->makeCustomer();
        $this->conv = $this->incoming($this->mb, $this->cust);
        $this->file = ClientFile::fileFor($this->conv->id);
        $this->actor = $this->makeUser(true);
    }

    public function test_stage_with_a_named_owner_assigns_every_conversation()
    {
        $this->setup_file();
        $second = $this->incoming($this->mb, $this->cust, 'again');
        $abby = $this->agent([$this->mb], 'Abby');
        $this->stage('Intake')->update(['owner_user_id' => $abby->id]);

        FileService::moveStage($this->file, $this->stage('Intake'), $this->actor);

        $this->assertSame($abby->id, $this->file->fresh()->owner_user_id);
        $this->assertSame($abby->id, $this->conv->fresh()->user_id);
        $this->assertSame($abby->id, $second->fresh()->user_id);
    }

    public function test_pool_stage_unassigns_the_file()
    {
        $this->setup_file();
        $abby = $this->agent([$this->mb], 'Abby');
        $this->stage('Intake')->update(['owner_user_id' => $abby->id]);
        FileService::moveStage($this->file, $this->stage('Intake'), $this->actor);

        FileService::moveStage($this->file->fresh(), $this->stage('Prep'), $this->actor);

        $this->assertNull($this->file->fresh()->owner_user_id);
        $this->assertNull($this->conv->fresh()->user_id);
    }

    public function test_take_and_release()
    {
        $this->setup_file();
        $preparer = $this->agent([$this->mb], 'Pat');

        FileService::take($this->file, $preparer);
        $this->assertSame($preparer->id, $this->file->fresh()->owner_user_id);
        $this->assertSame($preparer->id, $this->conv->fresh()->user_id);

        FileService::release($this->file->fresh(), $preparer);
        $this->assertNull($this->file->fresh()->owner_user_id);
        $this->assertNull($this->conv->fresh()->user_id);
    }

    public function test_new_email_on_an_owned_file_goes_to_the_owner()
    {
        $this->setup_file();
        $preparer = $this->agent([$this->mb], 'Pat');
        FileService::take($this->file, $preparer);

        $next = $this->incoming($this->mb, $this->cust, 'more');

        $this->assertSame($preparer->id, $next->user_id);
    }

    public function test_new_email_on_a_pool_file_stays_unassigned()
    {
        $this->setup_file();

        $next = $this->incoming($this->mb, $this->cust, 'more');

        $this->assertNull($next->user_id);
    }

    public function test_assigning_creates_a_thread_line_item_for_the_actor()
    {
        $this->setup_file();
        $preparer = $this->agent([$this->mb], 'Pat');

        FileService::take($this->file, $preparer);

        $line = \App\Thread::where('conversation_id', $this->conv->id)
            ->where('type', \App\Thread::TYPE_LINEITEM)->orderBy('id', 'desc')->first();
        $this->assertNotNull($line);
        $this->assertSame($preparer->id, $line->user_id);
        $this->assertSame($preparer->id, $line->created_by_user_id);
    }

    public function test_no_change_makes_no_extra_line_items()
    {
        $this->setup_file();
        $preparer = $this->agent([$this->mb], 'Pat');
        FileService::take($this->file, $preparer);
        $before = \App\Thread::where('conversation_id', $this->conv->id)->count();

        FileService::take($this->file->fresh(), $preparer);

        $this->assertSame($before, \App\Thread::where('conversation_id', $this->conv->id)->count());
    }

    public function test_moving_stage_records_who_and_when()
    {
        $this->setup_file();
        FileService::moveStage($this->file, $this->stage('Prep'), $this->actor);

        $texts = collect($this->file->fresh()->events())->pluck('text')->implode('|');
        $this->assertStringContainsString('Stage: Engagement requested to Prep', $texts);
        $this->assertNotNull($this->file->fresh()->stage_changed_at);
    }

    public function test_open_new_file_moves_the_conversation_into_it()
    {
        $this->setup_file();
        $old = $this->file;

        $new = FileService::openNew($this->conv, '2026 T2', $this->actor);

        $this->assertNotSame($old->id, $new->id);
        $this->assertSame($new->id, ClientFile::fileFor($this->conv->id)->id);
        $this->assertSame('2026 T2', $new->label);
    }

    public function test_days_in_stage()
    {
        $this->setup_file();
        $this->assertSame(0, $this->file->daysInStage());

        $this->file->stage_changed_at = now()->subDays(6);
        $this->file->save();

        $this->assertSame(6, $this->file->fresh()->daysInStage());
    }
}

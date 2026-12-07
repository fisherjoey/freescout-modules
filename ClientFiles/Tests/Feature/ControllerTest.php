<?php

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Tests\TestCase;

class ControllerTest extends TestCase
{
    private function ctl()
    {
        return $this->app->make(ClientFilesController::class);
    }

    private function post(array $data = [])
    {
        return Request::create('/', 'POST', $data);
    }

    public function test_stage_editor_is_admin_only()
    {
        \Auth::login($this->makeUser(false));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->ctl()->stages();
    }

    public function test_saving_stages_is_admin_only()
    {
        \Auth::login($this->makeUser(false));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->ctl()->saveStages($this->post(['stages' => []]));
    }

    public function test_admin_can_rename_reorder_and_add_stages()
    {
        \Auth::login($this->makeUser(true));
        $rows = [];
        foreach (Stage::ordered() as $i => $s) {
            $rows[$i] = ['id' => $s->id, 'name' => $s->name, 'is_final' => $s->is_final];
        }
        $rows[0]['name'] = 'Requested';
        $rows[] = ['name' => 'Archive'];

        $this->ctl()->saveStages($this->post(['stages' => $rows]));

        $names = Stage::ordered()->pluck('name')->all();
        $this->assertSame('Requested', $names[0]);
        $this->assertSame('Archive', end($names));
    }

    public function test_a_stage_in_use_cannot_be_deleted()
    {
        $admin = $this->makeUser(true);
        \Auth::login($admin);
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $inUse = ClientFile::fileFor($c->id)->stage_id;

        $this->ctl()->saveStages($this->post(['stages' => [['id' => $inUse, 'name' => 'x', 'delete' => 1]]]));

        $this->assertNotNull(Stage::find($inUse));
    }

    public function test_set_stage_take_and_release_over_the_controller()
    {
        $u = $this->makeUser(false);
        \Auth::login($u);
        $mb = $this->makeMailbox();
        $mb->users()->attach($u->id);
        $c = $this->incoming($mb, $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);

        $this->ctl()->setStage($this->post(['stage_id' => $this->stage('Prep')->id]), $file->id);
        $this->assertSame($this->stage('Prep')->id, $file->fresh()->stage_id);

        $this->ctl()->take($file->id);
        $this->assertSame($u->id, $c->fresh()->user_id);

        $this->ctl()->release($file->id);
        $this->assertNull($c->fresh()->user_id);
    }

    public function test_cannot_move_a_conversation_into_another_customers_file()
    {
        $u = $this->makeUser(true);
        \Auth::login($u);
        $mb = $this->makeMailbox();
        $mine = $this->incoming($mb, $this->makeCustomer());
        $other = $this->incoming($mb, $this->makeCustomer());
        $mb->users()->attach($u->id);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->ctl()->moveConversation($this->post(['file_id' => ClientFile::fileFor($other->id)->id]), $mine->id);
    }

    public function test_rename_ignores_blank_labels()
    {
        $u = $this->makeUser(false);
        \Auth::login($u);
        $mb = $this->makeMailbox();
        $mb->users()->attach($u->id);
        $c = $this->incoming($mb, $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);
        $label = $file->label;

        $this->ctl()->rename($this->post(['label' => '   ']), $file->id);
        $this->assertSame($label, $file->fresh()->label);

        $this->ctl()->rename($this->post(['label' => '2026 T1']), $file->id);
        $this->assertSame('2026 T1', $file->fresh()->label);
    }

    public function test_board_my_files_filter()
    {
        $u = $this->makeUser(false);
        \Auth::login($u);
        $mb = $this->makeMailbox();
        $mb->users()->attach($u->id); // the board lists only files the user may access
        $mine = ClientFile::fileFor($this->incoming($mb, $this->makeCustomer())->id);
        ClientFile::fileFor($this->incoming($mb, $this->makeCustomer())->id);
        \Modules\ClientFiles\Services\FileService::take($mine, $u);

        $all = $this->ctl()->board(Request::create('/', 'GET'))->getData()['files'];
        $only = $this->ctl()->board(Request::create('/', 'GET', ['mine' => 1]))->getData()['files'];

        $this->assertCount(2, $all);
        $this->assertCount(1, $only);
        $this->assertSame($mine->id, $only->first()->id);
    }

    private function fileInMailboxWithoutMe()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        return ClientFile::fileFor($c->id);
    }

    private function assertForbidden(callable $fn)
    {
        try {
            $fn();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
            return;
        }
        $this->fail('Expected a 403');
    }

    public function test_a_user_without_mailbox_access_cannot_change_stage()
    {
        $file = $this->fileInMailboxWithoutMe();
        $before = $file->stage_id;
        \Auth::login($this->makeUser(false));

        $this->assertForbidden(function () use ($file) {
            $this->ctl()->setStage($this->post(['stage_id' => $this->stage('Prep')->id]), $file->id);
        });
        $this->assertSame($before, $file->fresh()->stage_id);
    }

    public function test_a_user_without_mailbox_access_cannot_take_release_or_rename()
    {
        $file = $this->fileInMailboxWithoutMe();
        $label = $file->label;
        \Auth::login($this->makeUser(false));

        $this->assertForbidden(function () use ($file) { $this->ctl()->take($file->id); });
        $this->assertForbidden(function () use ($file) { $this->ctl()->release($file->id); });
        $this->assertForbidden(function () use ($file) {
            $this->ctl()->rename($this->post(['label' => 'hijacked']), $file->id);
        });
        $this->assertNull($file->fresh()->owner_user_id);
        $this->assertSame($label, $file->fresh()->label);
    }

    public function test_stage_id_must_be_a_plain_number()
    {
        \Auth::login($this->makeUser(true));
        $file = $this->fileInMailboxWithoutMe();

        foreach ([['stage_id' => [1]], ['stage_id' => '1; drop'], ['stage_id' => '']] as $bad) {
            try {
                $this->ctl()->setStage($this->post($bad), $file->id);
                $this->fail('Expected a 422');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }
    }

    public function test_array_label_is_ignored_not_a_500()
    {
        \Auth::login($this->makeUser(true));
        $file = $this->fileInMailboxWithoutMe();
        $label = $file->label;

        $this->ctl()->rename($this->post(['label' => ['x']]), $file->id);

        $this->assertSame($label, $file->fresh()->label);
    }
}

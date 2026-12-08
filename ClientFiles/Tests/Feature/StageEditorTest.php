<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Tests\TestCase;

class StageEditorTest extends TestCase
{
    private function ctl()
    {
        return $this->app->make(ClientFilesController::class);
    }

    /** Every current stage as the editor would post it, with $changes merged in by name. */
    private function rows(array $changes = [])
    {
        $rows = [];
        foreach (Stage::ordered() as $i => $s) {
            $rows[$i] = ['id' => $s->id, 'name' => $s->name, 'assign_mode' => $s->mode(),
                'owner_user_id' => $s->owner_user_id, 'is_final' => $s->is_final, 'users' => ['']];
            if (isset($changes[$s->name])) {
                $rows[$i] = array_merge($rows[$i], $changes[$s->name]);
            }
        }
        return $rows;
    }

    private function save(array $rows)
    {
        return $this->ctl()->saveStages(Request::create('/', 'POST', ['stages' => $rows]));
    }

    public function test_admin_saves_round_robin_with_a_list()
    {
        \Auth::login($this->makeUser(true));
        $a = $this->makeUser(false);
        $b = $this->makeUser(false);

        $this->save($this->rows(['Prep' => ['assign_mode' => 'round_robin', 'users' => ['', $b->id, $a->id]]]));

        $prep = $this->stage('Prep');
        $this->assertSame('round_robin', $prep->assign_mode);
        $this->assertNull($prep->owner_user_id);
        $this->assertSame([$a->id, $b->id], $prep->userIds());
    }

    public function test_switching_named_to_least_loaded_clears_the_named_owner()
    {
        \Auth::login($this->makeUser(true));
        $abby = $this->makeUser(false);
        $this->mode('Intake', 'named', [], $abby);

        $this->save($this->rows(['Intake' => ['assign_mode' => 'least_loaded', 'users' => [$abby->id]]]));

        $this->assertNull($this->stage('Intake')->owner_user_id);
        $this->assertSame('least_loaded', $this->stage('Intake')->mode());
    }

    public function test_named_without_a_person_becomes_a_pool_with_an_escaped_warning()
    {
        \Auth::login($this->makeUser(true));
        $rows = $this->rows(['Intake' => ['assign_mode' => 'named', 'owner_user_id' => '', 'name' => '<b>Intake</b>']]);

        $this->save($rows);

        $stage = Stage::where('name', '<b>Intake</b>')->first();
        $this->assertSame('pool', $stage->assign_mode);
        $flash = \Session::get('flash_warning_floating');
        $this->assertStringContainsString('&lt;b&gt;Intake&lt;/b&gt;', $flash);
        $this->assertStringNotContainsString('<b>', $flash);
    }

    public function test_old_style_form_without_a_mode_keeps_owner_means_named()
    {
        \Auth::login($this->makeUser(true));
        $abby = $this->makeUser(false);
        $rows = [];
        foreach (Stage::ordered() as $i => $s) {
            $rows[$i] = ['id' => $s->id, 'name' => $s->name, 'is_final' => $s->is_final];
        }
        $rows[1]['owner_user_id'] = $abby->id; // Intake

        $this->save($rows);

        $this->assertSame('named', $this->stage('Intake')->assign_mode);
        $this->assertSame($abby->id, $this->stage('Intake')->owner_user_id);
        $this->assertSame('pool', $this->stage('Prep')->assign_mode);
    }

    public function test_unknown_or_deleted_users_are_dropped_from_lists()
    {
        \Auth::login($this->makeUser(true));
        $a = $this->makeUser(false);
        $gone = $this->makeUser(false);
        $gone->status = \App\User::STATUS_DELETED;
        $gone->save();

        $this->save($this->rows(['Prep' => ['assign_mode' => 'least_loaded', 'users' => [$a->id, $gone->id, 999999]]]));

        $this->assertSame([$a->id], $this->stage('Prep')->userIds());
    }

    public function test_deleting_a_stage_removes_its_list()
    {
        \Auth::login($this->makeUser(true));
        $a = $this->makeUser(false);
        $extra = Stage::create(['name' => 'Extra', 'position' => 99, 'assign_mode' => 'round_robin']);
        $extra->setUserIds([$a->id]);

        $this->save([['id' => $extra->id, 'name' => 'Extra', 'delete' => 1]]);

        $this->assertNull(Stage::find($extra->id));
        $this->assertSame(0, \DB::table('cf_stage_users')->where('stage_id', $extra->id)->count());
    }

    public function test_non_admin_cannot_change_modes()
    {
        \Auth::login($this->makeUser(false));
        try {
            $this->save($this->rows(['Prep' => ['assign_mode' => 'round_robin']]));
            $this->fail('Expected 403');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame('pool', $this->stage('Prep')->assign_mode);
    }

    public function test_board_headers_show_each_mode_and_escape_names()
    {
        $u = $this->makeUser(true);
        \Auth::login($u);
        $evil = $this->makeUser(false, '<i>Eve</i>');
        $abby = $this->makeUser(false, 'Abby');
        $this->mode('Intake', 'named', [], $abby);
        $this->mode('Prep', 'round_robin', [$evil, $abby]);
        $this->mode('Review', 'least_loaded', []);
        $req = $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');

        $html = $this->ctl()->board($req)->render();

        $this->assertStringContainsString('Named person: Abby Test', $html);
        $this->assertStringContainsString('Round robin: &lt;i&gt;Eve&lt;/i&gt; Test, Abby Test', $html);
        $this->assertStringContainsString('Least loaded: nobody', $html);
        $this->assertMatchesRegularExpression('/cf-mode-label[^>]*>(<span[^>]*><\/span>)?Pool: anyone can take it</', $html);
        $this->assertStringNotContainsString('<i>Eve</i>', $html);
    }

    public function test_stage_editor_renders_modes_lists_and_a_nonced_script()
    {
        \Auth::login($this->makeUser(true));
        $a = $this->makeUser(false, 'Ann');
        $this->mode('Prep', 'least_loaded', [$a]);
        $this->bindRequest(Request::create('/client-files/stages', 'GET'), 'clientfiles.stages');

        $html = $this->ctl()->stages()->render();

        $this->assertMatchesRegularExpression('/<option value="least_loaded"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/value="' . $a->id . '"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/<script\s+nonce="[^"]+">\s*\(function \(\) \{\s*var form/', $html);
    }
}

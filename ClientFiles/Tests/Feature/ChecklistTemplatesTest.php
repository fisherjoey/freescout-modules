<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Services\Checklist;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Tests\TestCase;

/** Checklist templates by return type. */
class ChecklistTemplatesTest extends TestCase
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

    private function newFile()
    {
        return ClientFile::fileFor($this->incoming($this->mb, $this->makeCustomer())->id);
    }

    private function tpl($name)
    {
        $t = \DB::table('cf_checklist_templates')->where('name', $name)->first();
        $this->assertNotNull($t, $name);
        return $t;
    }

    private function names($file)
    {
        return Checklist::items($file)->pluck('name')->all();
    }

    private function json($response)
    {
        return [$response->getStatusCode(), json_decode($response->getContent(), true)];
    }

    private function expectHttp($code, callable $fn)
    {
        try {
            $fn();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame($code, $e->getStatusCode());
            return;
        }
        $this->fail('Expected HTTP ' . $code);
    }

    // Migration and defaults

    public function test_the_migration_seeds_four_templates_and_employee_keeps_the_old_items()
    {
        $this->assertSame(['Employee', 'Self-employed', 'Rental income', 'Corporate'], Checklist::templates()->pluck('name')->all());
        $this->assertSame('Employee', Checklist::defaultTemplate()->name);
        $this->assertSame(1, \DB::table('cf_checklist_templates')->where('is_default', 1)->count());
        $this->assertSame(['T4 slips', 'T5 / investment slips', 'Receipts', "Last year's return"], Checklist::defaults()->pluck('name')->all());
        $this->assertContains('Vehicle log', Checklist::defaults($this->tpl('Self-employed'))->pluck('name')->all());
        $this->assertSame(0, \DB::table('cf_checklist_defaults')->whereNull('template_id')->count());
    }

    public function test_the_migration_can_run_again_and_adopts_orphans_without_new_templates()
    {
        \DB::table('cf_checklist_defaults')->insert(['name' => 'Old row', 'position' => 9, 'created_at' => now(), 'updated_at' => now()]);

        (new \ClientFilesChecklistTemplates())->up();

        $this->assertSame(4, \DB::table('cf_checklist_templates')->count());
        $this->assertContains('Old row', Checklist::defaults()->pluck('name')->all());
    }

    public function test_a_new_file_gets_the_default_templates_items_and_return_type()
    {
        $file = $this->newFile();

        $this->assertSame((int) Checklist::defaultTemplate()->id, (int) $file->fresh()->template_id);
        $this->assertSame(['T4 slips', 'T5 / investment slips', 'Receipts', "Last year's return"], $this->names($file));
    }

    public function test_changing_the_default_template_changes_what_new_files_get()
    {
        Checklist::setDefaultTemplate($this->tpl('Rental income'));

        $file = $this->newFile();

        $this->assertSame((int) $this->tpl('Rental income')->id, (int) $file->fresh()->template_id);
        $this->assertContains('Property tax bill', $this->names($file));
        $this->assertSame(1, \DB::table('cf_checklist_templates')->where('is_default', 1)->count());
    }

    // Return type on a file

    public function test_an_untouched_checklist_is_replaced_by_the_new_types_items()
    {
        $file = $this->newFile();

        $r = Checklist::setReturnType($file, $this->tpl('Self-employed'), $this->staff);

        $this->assertTrue($r['changed']);
        $this->assertTrue($r['replaced']);
        $this->assertSame(Checklist::defaults($this->tpl('Self-employed'))->pluck('name')->all(), $this->names($file));
        $this->assertSame((int) $this->tpl('Self-employed')->id, (int) $file->fresh()->template_id);
        $this->assertContains('Return type: Employee to Self-employed. Checklist replaced with its items', $this->eventTexts($file));
    }

    public function test_a_received_item_means_work_so_only_missing_items_are_added()
    {
        $file = $this->newFile();
        $t4 = Checklist::items($file)->firstWhere('name', 'T4 slips')->id;
        Checklist::setStatus($file, $t4, Checklist::RECEIVED, $this->staff);

        $r = Checklist::setReturnType($file, $this->tpl('Self-employed'), $this->staff);

        $this->assertFalse($r['replaced']);
        $names = $this->names($file);
        foreach (['T4 slips', 'T5 / investment slips', 'Receipts', 'Vehicle log', 'GST/HST return'] as $n) {
            $this->assertContains($n, $names);
        }
        $this->assertSame(1, count(array_keys($names, "Last year's return")));
        $this->assertNotContains("Last year's return", $r['added']);
        $this->assertSame('received', Checklist::items($file)->firstWhere('name', 'T4 slips')->status);
        $this->assertSame(['T4 slips', 'T5 / investment slips', 'Receipts', "Last year's return"], array_slice($names, 0, 4));
        $texts = $this->eventTexts($file);
        $this->assertStringStartsWith('Return type: Employee to Self-employed. The checklist had work on it, so nothing was removed; added T4A slips', end($texts));
    }

    public function test_a_not_needed_item_also_counts_as_work()
    {
        $file = $this->newFile();
        Checklist::setStatus($file, Checklist::items($file)->first()->id, Checklist::NOT_NEEDED, $this->staff);

        $r = Checklist::setReturnType($file, $this->tpl('Corporate'), $this->staff);

        $this->assertFalse($r['replaced']);
        $this->assertContains('T4 slips', $this->names($file));
    }

    public function test_a_custom_item_counts_as_work_even_when_everything_is_outstanding()
    {
        $file = $this->newFile();
        Checklist::add($file, 'Daycare receipts', $this->staff);

        $r = Checklist::setReturnType($file, $this->tpl('Rental income'), $this->staff);

        $this->assertFalse($r['replaced']);
        $this->assertContains('Daycare receipts', $this->names($file));
        $this->assertContains('T4 slips', $this->names($file));
        $this->assertContains('Property tax bill', $this->names($file));
    }

    public function test_matching_is_by_name_ignoring_case()
    {
        $file = $this->newFile();
        Checklist::add($file, 'vehicle LOG', $this->staff);

        $r = Checklist::setReturnType($file, $this->tpl('Self-employed'), $this->staff);

        $this->assertNotContains('Vehicle log', $r['added']);
        $this->assertSame(1, count(array_filter($this->names($file), function ($n) {
            return strtolower($n) === 'vehicle log';
        })));
    }

    public function test_choosing_the_same_type_changes_nothing()
    {
        $file = $this->newFile();
        $before = count($this->eventTexts($file));

        $r = Checklist::setReturnType($file->fresh(), Checklist::defaultTemplate(), $this->staff);

        $this->assertFalse($r['changed']);
        $this->assertCount($before, $this->eventTexts($file));
        $this->assertCount(4, $this->names($file));
    }

    public function test_a_file_without_a_type_keeps_its_items()
    {
        $file = $this->newFile();
        \DB::table('cf_files')->where('id', $file->id)->update(['template_id' => null]);

        $r = Checklist::setReturnType($file->fresh(), $this->tpl('Corporate'), $this->staff);

        $this->assertFalse($r['replaced']);
        $this->assertContains('T4 slips', $this->names($file));
        $this->assertContains('Return type: not set to Corporate. The checklist had work on it, so nothing was removed; added Year end financial statements, Bank statements, General ledger, T4 summary, Last year\'s T2 return, Shareholder loan details', $this->eventTexts($file));
    }

    public function test_a_file_without_a_type_or_items_simply_gets_the_items()
    {
        $file = $this->newFile();
        \DB::table('cf_files')->where('id', $file->id)->update(['template_id' => null]);
        \DB::table('cf_file_items')->where('file_id', $file->id)->delete();

        $r = Checklist::setReturnType($file->fresh(), $this->tpl('Corporate'), $this->staff);

        $this->assertTrue($r['replaced']);
        $this->assertCount(6, $this->names($file));
    }

    // Controller: return type

    public function test_the_controller_says_what_it_did_in_plain_words()
    {
        $file = $this->newFile();
        \Auth::login($this->staff);

        [$code, $body] = $this->json($this->ctl()->returnType(Request::create('/', 'POST', ['template_id' => $this->tpl('Rental income')->id]), $file->id));
        $this->assertSame(200, $code);
        $this->assertSame('Return type set to Rental income. The checklist now has the Rental income items.', $body['msg']);

        Checklist::setStatus($file, Checklist::items($file)->first()->id, Checklist::RECEIVED, $this->staff);
        [, $body] = $this->json($this->ctl()->returnType(Request::create('/', 'POST', ['template_id' => $this->tpl('Employee')->id]), $file->id));
        $this->assertSame('Return type set to Employee. The checklist already had work on it, so nothing was removed. Added 3 items: T4 slips, T5 / investment slips, Receipts.', $body['msg']);
        $this->assertSame(['T4 slips', 'T5 / investment slips', 'Receipts'], $body['added']);

        [, $body] = $this->json($this->ctl()->returnType(Request::create('/', 'POST', ['template_id' => $this->tpl('Employee')->id]), $file->id));
        $this->assertFalse($body['changed']);
    }

    public function test_nothing_to_add_and_one_item_messages()
    {
        $t = $this->tpl('Employee');
        $this->assertSame('Return type set to Employee. The checklist already had work on it, so nothing was removed. Nothing needed adding.',
            ClientFilesController::returnTypeMessage($t, ['changed' => true, 'replaced' => false, 'added' => []]));
        $this->assertStringEndsWith('Added 1 item: :n stuff.', ClientFilesController::returnTypeMessage($t, ['changed' => true, 'replaced' => false, 'added' => [':n stuff']]));
    }

    public function test_return_type_needs_access_a_real_template_and_a_plain_id()
    {
        $file = $this->newFile();
        $corp = $this->tpl('Corporate')->id;
        \Auth::login($this->agent([$this->makeMailbox()]));
        $this->expectHttp(403, function () use ($file, $corp) {
            $this->ctl()->returnType(Request::create('/', 'POST', ['template_id' => $corp]), $file->id);
        });
        \Auth::login($this->staff);
        $this->expectHttp(404, function () use ($file) {
            $this->ctl()->returnType(Request::create('/', 'POST', ['template_id' => 999999]), $file->id);
        });
        foreach ([[$corp], 'x1', ''] as $bad) {
            $this->expectHttp(422, function () use ($file, $bad) {
                $this->ctl()->returnType(Request::create('/', 'POST', ['template_id' => $bad]), $file->id);
            });
        }
        $this->assertSame((int) Checklist::defaultTemplate()->id, (int) $file->fresh()->template_id);
    }

    // Admin: templates

    public function test_admin_pages_and_actions_are_admin_only()
    {
        \Auth::login($this->staff);
        $emp = $this->tpl('Employee');
        $calls = [
            function () { $this->ctl()->checklistDefaults(Request::create('/', 'GET')); },
            function () use ($emp) { $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['template_id' => $emp->id, 'names' => 'x'])); },
            function () { $this->ctl()->templateCreate(Request::create('/', 'POST', ['name' => 'Students'])); },
            function () use ($emp) { $this->ctl()->templateDelete($emp->id); },
        ];
        foreach ($calls as $call) {
            $this->expectHttp(403, $call);
        }
        $this->assertSame(4, Checklist::templates()->count());
        $this->assertCount(4, Checklist::defaults($emp));
    }

    public function test_admin_adds_a_checklist_and_names_must_be_unique_and_not_blank()
    {
        \Auth::login($this->makeUser(true));

        $this->ctl()->templateCreate(Request::create('/', 'POST', ['name' => '  Students ']));
        $this->assertSame('Students', Checklist::templates()->last()->name);

        $this->ctl()->templateCreate(Request::create('/', 'POST', ['name' => 'self-EMPLOYED']));
        $this->assertStringContainsString('There is already a checklist called', session('flash_error_floating'));
        $this->ctl()->templateCreate(Request::create('/', 'POST', ['name' => '   ']));
        $this->assertSame('Give the checklist a name.', session('flash_error_floating'));
        $this->assertSame(5, Checklist::templates()->count());
    }

    public function test_admin_saves_items_renames_and_makes_a_template_the_default()
    {
        \Auth::login($this->makeUser(true));
        $rent = $this->tpl('Rental income');

        $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['template_id' => $rent->id, 'name' => 'Rental property',
            'names' => "Rent roll\nProperty tax bill\n\nRent roll", 'is_default' => '1']));

        $rent = Checklist::template($rent->id);
        $this->assertSame('Rental property', $rent->name);
        $this->assertSame(['Rent roll', 'Property tax bill'], Checklist::defaults($rent)->pluck('name')->all());
        $this->assertSame((int) $rent->id, (int) Checklist::defaultTemplate()->id);
        $this->assertSame(1, \DB::table('cf_checklist_templates')->where('is_default', 1)->count());
        $this->assertCount(4, Checklist::defaults($this->tpl('Employee')));
    }

    public function test_renaming_to_a_taken_name_saves_nothing_and_says_so_escaped()
    {
        \Auth::login($this->makeUser(true));
        Checklist::renameTemplate($this->tpl('Corporate'), '<b>Corp</b> [x](http://evil)');
        $rent = $this->tpl('Rental income');

        $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['template_id' => $rent->id, 'name' => '<B>corp</b> [x](http://evil)', 'names' => 'Only this']));

        $this->assertSame('Rental income', Checklist::template($rent->id)->name);
        $this->assertNotSame(['Only this'], Checklist::defaults($rent)->pluck('name')->all());
        $flash = session('flash_error_floating');
        $this->assertStringNotContainsString('<B>', $flash);
        $this->assertStringNotContainsString('](', $flash);
        $this->assertStringContainsString('&lt;B&gt;corp&lt;/b&gt;', $flash);
    }

    public function test_saving_without_a_template_id_saves_the_default_one()
    {
        \Auth::login($this->makeUser(true));
        Checklist::setDefaultTemplate($this->tpl('Corporate'));

        $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['names' => "A\nB"]));

        $this->assertSame(['A', 'B'], Checklist::defaults($this->tpl('Corporate'))->pluck('name')->all());
        $this->assertCount(4, Checklist::defaults($this->tpl('Employee')));
    }

    public function test_deleting_keeps_file_items_moves_the_default_and_never_removes_the_last()
    {
        \Auth::login($this->makeUser(true));
        $file = $this->newFile();
        $emp = $this->tpl('Employee');

        $this->ctl()->templateDelete($emp->id);

        $this->assertNull(Checklist::template($emp->id));
        $this->assertNull($file->fresh()->template_id);
        $this->assertCount(4, Checklist::items($file));
        $this->assertSame('Self-employed', Checklist::defaultTemplate()->name);
        $this->assertSame(0, \DB::table('cf_checklist_defaults')->where('template_id', $emp->id)->count());

        foreach (['Self-employed', 'Rental income'] as $n) {
            $this->ctl()->templateDelete($this->tpl($n)->id);
        }
        $last = $this->tpl('Corporate');
        $this->ctl()->templateDelete($last->id);
        $this->assertNotNull(Checklist::template($last->id));
        $this->assertStringContainsString('At least one checklist must exist', session('flash_error_floating'));
        $this->assertSame(1, (int) Checklist::template($last->id)->is_default);
    }

    public function test_the_page_shows_tabs_the_default_and_the_current_items_escaped()
    {
        \Auth::login($this->makeUser(true));
        $rent = $this->tpl('Rental income');
        Checklist::renameTemplate($rent, '<i>Rent</i>');
        Checklist::saveDefaults(['<b>Lease</b>'], $rent);
        $this->bindRequest(Request::create('/client-files/checklist', 'GET', ['template' => $rent->id]), 'clientfiles.checklist');

        $html = $this->ctl()->checklistDefaults(Request::create('/client-files/checklist', 'GET', ['template' => $rent->id]))->render();

        $this->assertStringContainsString('<h1>Checklists</h1>', $html);
        $this->assertMatchesRegularExpression('/cf-tpl-tab\s+is-current\s*"\s+aria-current="page"\s*>&lt;i&gt;Rent&lt;\/i&gt;/', $html);
        $this->assertMatchesRegularExpression('/>Employee <span class="cf-chip cf-chip-blue cf-tpl-default">Default<\/span>/', $html);
        $this->assertStringContainsString('&lt;b&gt;Lease&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Lease', $html);
        $this->assertStringNotContainsString('<i>Rent', $html);
        $this->assertStringContainsString('name="template_id" value="' . $rent->id . '"', $html);
        $this->assertStringContainsString('Make this the checklist new files get', $html);
        $this->assertStringContainsString('Delete this checklist', $html);
    }

    public function test_the_only_checklist_offers_no_delete()
    {
        \Auth::login($this->makeUser(true));
        foreach (['Self-employed', 'Rental income', 'Corporate'] as $n) {
            Checklist::deleteTemplate($this->tpl($n));
        }
        $this->bindRequest(Request::create('/client-files/checklist', 'GET'), 'clientfiles.checklist');

        $html = $this->ctl()->checklistDefaults()->render();

        $this->assertStringNotContainsString('Delete this checklist', $html);
        $this->assertStringContainsString('This is the only checklist, so it cannot be deleted.', $html);
        $this->assertStringContainsString('New files get this checklist', $html);
    }

    public function test_array_parameters_are_422()
    {
        \Auth::login($this->makeUser(true));
        $emp = $this->tpl('Employee');
        $cases = [
            function () use ($emp) { $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['template_id' => [$emp->id], 'names' => 'x'])); },
            function () use ($emp) { $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['template_id' => $emp->id, 'name' => ['x'], 'names' => 'x'])); },
            function () use ($emp) { $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['template_id' => $emp->id, 'is_default' => ['1'], 'names' => 'x'])); },
            function () use ($emp) { $this->ctl()->saveChecklistDefaults(Request::create('/', 'POST', ['template_id' => 'abc', 'names' => 'x'])); },
            function () { $this->ctl()->templateCreate(Request::create('/', 'POST', ['name' => ['x']])); },
            function () { $this->ctl()->checklistDefaults(Request::create('/', 'GET', ['template' => ['1']])); },
        ];
        foreach ($cases as $call) {
            $this->expectHttp(422, $call);
        }
        $this->assertCount(4, Checklist::defaults($emp));
        $this->assertSame(4, Checklist::templates()->count());
    }

    // Bar

    public function test_the_bar_shows_the_return_type_picker_escaped()
    {
        Checklist::renameTemplate($this->tpl('Corporate'), '<b>Corp</b>');
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        \Auth::login($this->staff);

        $html = ClientFilesController::barHtml($conv);

        $this->assertMatchesRegularExpression('/<label class="cf-field-label" for="cf-type-' . $conv->id . '"[^>]*>Return type<\/label>/', $html);
        $this->assertMatchesRegularExpression('/<option value="' . $this->tpl('Employee')->id . '"\s+selected\s*>Employee<\/option>/', $html);
        $this->assertStringContainsString('&lt;b&gt;Corp&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Corp', $html);
        $this->assertStringNotContainsString('Not set', $html);
    }

    public function test_the_bar_says_not_set_when_the_type_is_gone()
    {
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        \DB::table('cf_files')->where('id', ClientFile::fileFor($conv->id)->id)->update(['template_id' => null]);
        \Auth::login($this->staff);

        $html = ClientFilesController::barHtml($conv);

        $this->assertMatchesRegularExpression('/<option value=""\s+selected\s*>Not set<\/option>/', $html);
    }

    public function test_the_board_links_to_checklists()
    {
        \Auth::login($this->makeUser(true));
        $req = $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');

        $html = $this->ctl()->board($req)->render();

        $this->assertStringContainsString('</span> Checklists</a>', $html);
    }
}

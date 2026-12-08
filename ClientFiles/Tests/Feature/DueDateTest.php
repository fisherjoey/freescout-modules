<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Services\DueDates;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Tests\TestCase;

class DueDateTest extends TestCase
{
    private $mb;
    private $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mb = $this->makeMailbox();
        $this->staff = $this->agent([$this->mb], 'Sue');
        DueDates::$now = Carbon::create(2027, 3, 1, 10, 0, 0);
    }

    private function ctl()
    {
        return $this->app->make(ClientFilesController::class);
    }

    private function newFile($customer = null)
    {
        return ClientFile::fileFor($this->incoming($this->mb, $customer ?: $this->makeCustomer())->id);
    }

    private function due($file, $date)
    {
        \DB::table('cf_files')->where('id', $file->id)->update(['due_date' => $date]);
        return $file->fresh();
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

    // State

    public function test_a_file_without_a_due_date_is_none()
    {
        $file = $this->newFile();
        $this->assertSame('none', FileService::dueState($file));
        $this->assertSame('No due date', DueDates::label($file));
    }

    public function test_more_than_fourteen_days_away_is_ok()
    {
        $file = $this->due($this->newFile(), '2027-03-16');
        $this->assertSame('ok', FileService::dueState($file));
        $this->assertSame('On track', DueDates::label($file));
    }

    public function test_exactly_fourteen_days_away_is_soon()
    {
        $file = $this->due($this->newFile(), '2027-03-15');
        $this->assertSame('soon', FileService::dueState($file));
        $this->assertSame('Due in 14 days', DueDates::label($file));
    }

    public function test_due_today_and_tomorrow_are_soon_not_late()
    {
        $file = $this->due($this->newFile(), '2027-03-01');
        $this->assertSame('soon', FileService::dueState($file));
        $this->assertSame('Due today', DueDates::label($file));
        $file = $this->due($file, '2027-03-02');
        $this->assertSame('Due tomorrow', DueDates::label($file));
    }

    public function test_past_due_and_open_is_late()
    {
        $file = $this->due($this->newFile(), '2027-02-28');
        $this->assertSame('late', FileService::dueState($file));
        $this->assertSame('Late by 1 day', DueDates::label($file));
        $file = $this->due($file, '2027-02-26');
        $this->assertSame('Late by 3 days', DueDates::label($file));
    }

    public function test_a_file_in_the_final_stage_is_never_late()
    {
        $file = $this->due($this->newFile(), '2027-01-10');
        FileService::moveStage($file, Stage::where('is_final', 1)->first(), $this->staff);
        $this->assertSame('ok', FileService::dueState($file->fresh()));
        // Even before closed_at is set, being at a final stage counts.
        \DB::table('cf_files')->where('id', $file->id)->update(['closed_at' => null]);
        $this->assertSame('ok', FileService::dueState($file->fresh()));
    }

    public function test_the_clock_is_injectable()
    {
        $file = $this->due($this->newFile(), '2027-04-30');
        $this->assertSame('ok', FileService::dueState($file));
        DueDates::$now = Carbon::create(2027, 4, 20);
        $this->assertSame('soon', FileService::dueState($file));
        DueDates::$now = '2027-05-01 08:00:00';
        $this->assertSame('late', FileService::dueState($file));
    }

    // Parsing

    public function test_parse_accepts_real_dates_within_three_years()
    {
        $this->assertSame('2027-04-30', DueDates::parse('2027-04-30')->format('Y-m-d'));
        $this->assertSame('2030-03-01', DueDates::parse('2030-03-01')->format('Y-m-d'));
        $this->assertSame('2024-03-01', DueDates::parse(' 2024-03-01 ')->format('Y-m-d'));
    }

    public function test_parse_refuses_bad_and_far_dates_with_a_plain_message()
    {
        foreach (['2027-02-30', '30/04/2027', 'tomorrow', '2027-4-3', '', '2030-03-02', '2024-02-29'] as $bad) {
            try {
                DueDates::parse($bad);
                $this->fail('Accepted ' . $bad);
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
                $this->assertStringNotContainsString("\u{2014}", $e->getMessage());
            }
        }
    }

    // Default for new files

    public function test_no_default_means_new_files_have_no_due_date()
    {
        $this->assertNull(DueDates::defaultDate());
        $this->assertSame('none', FileService::dueState($this->newFile()));
    }

    public function test_default_is_this_year_until_the_day_passes_then_next_year()
    {
        DueDates::setDefaultRule(4, 30);
        $this->assertSame('2027-04-30', DueDates::defaultDate()->format('Y-m-d'));
        DueDates::$now = Carbon::create(2027, 4, 30, 23, 0);
        $this->assertSame('2027-04-30', DueDates::defaultDate()->format('Y-m-d'));
        DueDates::$now = Carbon::create(2027, 5, 1, 0, 5);
        $this->assertSame('2028-04-30', DueDates::defaultDate()->format('Y-m-d'));
    }

    public function test_default_rule_refuses_days_that_do_not_exist_every_year()
    {
        $this->assertFalse(DueDates::setDefaultRule(2, 29));
        $this->assertFalse(DueDates::setDefaultRule(4, 31));
        $this->assertFalse(DueDates::setDefaultRule(13, 1));
        $this->assertFalse(DueDates::setDefaultRule(0, 10));
        $this->assertNull(DueDates::defaultRule());
        $this->assertTrue(DueDates::setDefaultRule(12, 31));
        $this->assertSame([12, 31], DueDates::defaultRule());
    }

    public function test_new_files_get_the_default_and_say_so_in_the_history()
    {
        DueDates::setDefaultRule(4, 30);

        $file = $this->newFile();
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        $byHand = FileService::openNew($conv, 'Second', $this->staff);

        $this->assertSame('2027-04-30', DueDates::dateOf($file)->format('Y-m-d'));
        $this->assertSame('2027-04-30', \DB::table('cf_files')->where('id', $byHand->id)->value('due_date'));
        $this->assertContains('Due date set to Apr 30, 2027 (the default for new files)', $this->eventTexts($file));
    }

    // Changing

    public function test_setting_changing_and_clearing_are_logged_and_fire_the_hook()
    {
        $file = $this->newFile();
        $hooks = $this->recordHooks();

        $this->assertTrue(FileService::setDueDate($file, '2027-04-30', $this->staff));
        $this->assertTrue(FileService::setDueDate($file, '2027-05-15', $this->staff));
        $this->assertTrue(FileService::setDueDate($file, '', $this->staff));

        $texts = $this->eventTexts($file);
        $this->assertContains('Due date set to Apr 30, 2027', $texts);
        $this->assertContains('Due date: Apr 30, 2027 to May 15, 2027', $texts);
        $this->assertContains('Due date cleared (was May 15, 2027)', $texts);
        $calls = $this->hooksNamed($hooks, 'clientfiles.due_date_changed');
        $this->assertCount(3, $calls);
        $this->assertSame([null, '2027-04-30'], [$calls[0][1], $calls[0][2]]);
        $this->assertSame(['2027-04-30', '2027-05-15'], [$calls[1][1], $calls[1][2]]);
        $this->assertSame(['2027-05-15', null], [$calls[2][1], $calls[2][2]]);
        $this->assertSame($file->id, $calls[0][0]->id);
        $this->assertSame($this->staff->id, $calls[0][3]->id);
        $this->assertNull(\DB::table('cf_files')->where('id', $file->id)->value('due_date'));
    }

    public function test_the_same_date_again_changes_nothing()
    {
        $file = $this->newFile();
        FileService::setDueDate($file, '2027-04-30', $this->staff);
        $before = count($this->eventTexts($file));
        $hooks = $this->recordHooks();

        $this->assertFalse(FileService::setDueDate($file->fresh(), '2027-04-30', $this->staff));
        $this->assertFalse(FileService::setDueDate($this->due($file, null), null, $this->staff));

        $this->assertCount($before, $this->eventTexts($file));
        $this->assertCount(0, $this->hooksNamed($hooks, 'clientfiles.due_date_changed'));
    }

    public function test_a_bad_date_changes_nothing()
    {
        $file = $this->due($this->newFile(), '2027-04-30');
        $hooks = $this->recordHooks();
        try {
            FileService::setDueDate($file, '2027-13-01', $this->staff);
            $this->fail('Accepted a bad date');
        } catch (\InvalidArgumentException $e) {
        }
        $this->assertSame('2027-04-30', \DB::table('cf_files')->where('id', $file->id)->value('due_date'));
        $this->assertCount(0, $hooks);
    }

    // Controller

    public function test_staff_with_access_set_the_date_over_the_controller()
    {
        $file = $this->newFile();
        \Auth::login($this->staff);

        [$code, $body] = $this->json($this->ctl()->dueDate(Request::create('/', 'POST', ['due_date' => '2027-03-10']), $file->id));

        $this->assertSame(200, $code);
        $this->assertSame('2027-03-10', $body['due_date']);
        $this->assertSame('Mar 10, 2027', $body['date_text']);
        $this->assertSame('soon', $body['state']);
        $this->assertSame('Due in 9 days', $body['label']);
        $this->assertSame('2027-03-10', \DB::table('cf_files')->where('id', $file->id)->value('due_date'));
        $this->assertSame($this->staff->id, (int) \DB::table('cf_events')->where('file_id', $file->id)->orderBy('id', 'desc')->value('user_id'));
    }

    public function test_an_empty_date_clears_it_over_the_controller()
    {
        $file = $this->due($this->newFile(), '2027-04-30');
        \Auth::login($this->staff);

        [$code, $body] = $this->json($this->ctl()->dueDate(Request::create('/', 'POST', ['due_date' => '']), $file->id));

        $this->assertSame(200, $code);
        $this->assertNull($body['due_date']);
        $this->assertSame('none', $body['state']);
    }

    public function test_a_bad_date_over_the_controller_is_a_422_with_a_message()
    {
        $file = $this->newFile();
        \Auth::login($this->staff);

        [$code, $body] = $this->json($this->ctl()->dueDate(Request::create('/', 'POST', ['due_date' => '2040-01-01']), $file->id));

        $this->assertSame(422, $code);
        $this->assertSame('Pick a due date within 3 years of today.', $body['msg']);
        $this->expectHttp(422, function () use ($file) {
            $this->ctl()->dueDate(Request::create('/', 'POST', ['due_date' => ['2027-04-30']]), $file->id);
        });
        $this->assertNull(\DB::table('cf_files')->where('id', $file->id)->value('due_date'));
    }

    public function test_someone_who_cannot_open_the_file_gets_403()
    {
        $file = $this->newFile();
        \Auth::login($this->agent([$this->makeMailbox()]));

        $this->expectHttp(403, function () use ($file) {
            $this->ctl()->dueDate(Request::create('/', 'POST', ['due_date' => '2027-04-30']), $file->id);
        });
        $this->assertNull(\DB::table('cf_files')->where('id', $file->id)->value('due_date'));
    }

    public function test_the_default_setting_is_admin_only()
    {
        \Auth::login($this->staff);
        $this->expectHttp(403, function () {
            $this->ctl()->saveDueDefault(Request::create('/', 'POST', ['due_default' => 'fixed', 'due_month' => '4', 'due_day' => '30']));
        });
        $this->assertNull(DueDates::defaultRule());
    }

    public function test_admin_saves_and_clears_the_default()
    {
        \Auth::login($this->makeUser(true));

        $this->ctl()->saveDueDefault(Request::create('/', 'POST', ['due_default' => 'fixed', 'due_month' => '4', 'due_day' => '30']));
        $this->assertSame([4, 30], DueDates::defaultRule());
        $this->assertSame('New files will be due April 30, 2027.', session('flash_success_floating'));

        $this->ctl()->saveDueDefault(Request::create('/', 'POST', ['due_default' => 'fixed', 'due_month' => '2', 'due_day' => '29']));
        $this->assertSame([4, 30], DueDates::defaultRule());
        $this->assertStringContainsString('February 29', session('flash_error_floating'));

        $this->ctl()->saveDueDefault(Request::create('/', 'POST', ['due_default' => 'none']));
        $this->assertNull(DueDates::defaultRule());
    }

    public function test_array_parameters_on_the_default_setting_are_422()
    {
        \Auth::login($this->makeUser(true));
        foreach ([['due_default' => ['fixed']], ['due_default' => 'fixed', 'due_month' => ['4'], 'due_day' => '30'],
            ['due_default' => 'fixed', 'due_month' => '4', 'due_day' => ['30']]] as $data) {
            $this->expectHttp(422, function () use ($data) {
                $this->ctl()->saveDueDefault(Request::create('/', 'POST', $data));
            });
        }
        $this->assertNull(DueDates::defaultRule());
    }

    public function test_the_stage_editor_shows_the_default_and_what_it_means_today()
    {
        DueDates::setDefaultRule(4, 30);
        \Auth::login($this->makeUser(true));
        $this->bindRequest(Request::create('/client-files/stages', 'GET'), 'clientfiles.stages');

        $html = $this->ctl()->stages()->render();

        $this->assertStringContainsString('Default due date for new files', $html);
        $this->assertMatchesRegularExpression('/value="fixed"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/<option value="4"\s+selected\s*>April<\/option>/', $html);
        $this->assertMatchesRegularExpression('/<option value="30"\s+selected\s*>30<\/option>/', $html);
        $this->assertStringContainsString('A file opened today is due April 30, 2027.', $html);
    }

    // Screens

    private function board(array $query = [])
    {
        \Auth::check() || \Auth::login($this->makeUser(true));
        $req = $this->bindRequest(Request::create('/client-files', 'GET', $query), 'clientfiles.board');
        return $this->ctl()->board($req);
    }

    private function card($html, $file_id)
    {
        $this->assertTrue((bool) preg_match('/<li class="list-group-item cf-card" data-file="' . $file_id . '">(.*?)<\/li>/s', $html, $m));
        return $m[1];
    }

    public function test_board_cards_show_the_due_chip_in_words_and_colour()
    {
        $late = $this->due($this->newFile(), '2027-02-27');
        $soon = $this->due($this->newFile(), '2027-03-04');
        $ok = $this->due($this->newFile(), '2027-04-30');
        $none = $this->newFile();

        $html = $this->board()->render();

        $this->assertMatchesRegularExpression('/cf-chip-red cf-card-due" data-state="late"[^>]*><span[^>]*><\/span>Late by 2 days/', $this->card($html, $late->id));
        $this->assertMatchesRegularExpression('/cf-chip-amber cf-card-due" data-state="soon"[^>]*><span[^>]*><\/span>Due in 3 days/', $this->card($html, $soon->id));
        $this->assertMatchesRegularExpression('/cf-card-due" data-state="ok" title="Due Apr 30, 2027"><span[^>]*><\/span>Due Apr 30</', $this->card($html, $ok->id));
        $this->assertStringNotContainsString('cf-card-due', $this->card($html, $none->id));
    }

    public function test_board_sorts_by_due_date_with_undated_files_last()
    {
        $a = $this->due($this->newFile(), '2027-06-01');
        $b = $this->newFile();
        $c = $this->due($this->newFile(), '2027-03-20');
        $d = $this->due($this->newFile(), '2027-02-01');

        $ids = $this->board(['sort' => 'due'])->getData()['files']->pluck('id')->all();

        $this->assertSame([$d->id, $c->id, $a->id, $b->id], $ids);
    }

    public function test_board_sorts_by_days_in_stage_and_defaults_to_stage_order()
    {
        $a = $this->newFile();
        $b = $this->newFile();
        $c = $this->newFile();
        \DB::table('cf_files')->where('id', $a->id)->update(['stage_changed_at' => now()->subDays(2)]);
        \DB::table('cf_files')->where('id', $b->id)->update(['stage_changed_at' => now()->subDays(9)]);
        \DB::table('cf_files')->where('id', $c->id)->update(['stage_changed_at' => now()->subDays(5)]);

        $days = $this->board(['sort' => 'days'])->getData()['files']->pluck('id')->all();
        $default = $this->board()->getData()['files']->pluck('id')->all();
        $unknown = $this->board(['sort' => 'nonsense'])->getData();

        $this->assertSame([$b->id, $c->id, $a->id], $days);
        $this->assertSame([$b->id, $c->id, $a->id], $default); // first in the stage first
        $this->assertSame('stage', $unknown['sort']);
        $this->expectHttp(422, function () {
            $this->board(['sort' => ['due']]);
        });
    }

    public function test_due_sort_keeps_stage_order_for_equal_dates()
    {
        $a = $this->due($this->newFile(), '2027-04-30');
        $b = $this->due($this->newFile(), '2027-04-30');
        \DB::table('cf_files')->where('id', $b->id)->update(['stage_changed_at' => now()->subDays(3)]);

        $ids = $this->board(['sort' => 'due'])->getData()['files']->pluck('id')->all();

        $this->assertSame([$b->id, $a->id], $ids);
    }

    public function test_the_sort_control_shows_the_choice_and_keeps_my_files()
    {
        $html = $this->board(['sort' => 'due', 'mine' => '1'])->render();

        $this->assertMatchesRegularExpression('/<option value="due"\s+selected\s*>Due date, soonest first<\/option>/', $html);
        $this->assertStringContainsString('Stage order (default)', $html);
        $this->assertStringContainsString('<input type="hidden" name="mine" value="1">', $html);
        $this->assertStringContainsString('client-files?mine=1&amp;sort=due', $html);
    }

    public function test_the_bar_has_a_due_field_with_clear_and_a_worded_state()
    {
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        $file = $this->due(ClientFile::fileFor($conv->id), '2027-02-20');
        \Auth::login($this->staff);

        $html = ClientFilesController::barHtml($conv);

        $this->assertMatchesRegularExpression('/<label class="cf-field-label" for="cf-due-' . $conv->id . '"[^>]*>Due<\/label>/', $html);
        $this->assertStringContainsString('type="date"', $html);
        $this->assertStringContainsString('value="2027-02-20"', $html);
        $this->assertStringContainsString('min="2024-03-01" max="2030-03-01"', $html);
        $this->assertMatchesRegularExpression('/class="cf-link-btn cf-due-clear"\s*>Clear</', $html);
        $this->assertMatchesRegularExpression('/cf-chip-red cf-due-state"[^>]*><span[^>]*><\/span>Late by 9 days/', $html);
        $this->assertStringContainsString('data-state="late"', $html);
    }

    public function test_the_bar_without_a_due_date_hides_clear()
    {
        $conv = $this->incoming($this->mb, $this->makeCustomer());
        \Auth::login($this->staff);

        $html = ClientFilesController::barHtml($conv);

        $this->assertMatchesRegularExpression('/cf-due-clear"\s+hidden/', $html);
        $this->assertStringContainsString('No due date', $html);
        $this->assertStringContainsString('value=""', $html);
    }

    public function test_the_customer_sidebar_lists_due_dates_of_open_files_only()
    {
        $cust = $this->makeCustomer();
        $done = $this->due($this->newFile($cust), '2027-02-01');
        FileService::moveStage($done, Stage::where('is_final', 1)->first(), $this->staff);
        $open = $this->due($this->newFile($cust), '2027-03-05');
        \Auth::login($this->staff);

        ob_start();
        \Eventy::action('customer.profile.extra', $cust, '');
        $html = ob_get_clean();

        $this->assertSame(1, substr_count($html, 'cf-side-due'));
        $this->assertStringContainsString('Due in 4 days', $html);
        $this->assertStringNotContainsString('Late', $html);
    }
}

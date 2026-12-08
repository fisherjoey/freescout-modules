<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Illuminate\Http\Request;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Http\Controllers\ClientFilesController;
use Modules\ClientFiles\Services\Checklist;
use Modules\ClientFiles\Services\Households;
use Modules\ClientFiles\Tests\TestCase;

/** The 0.3.0 screens: nonces on every inline block, escaping, no browser dialogs, admin guards. */
class UiRenderTest extends TestCase
{
    private function ctl()
    {
        return $this->app->make(ClientFilesController::class);
    }

    /**
     * Every inline <script> and <style> of the module carries a CSP nonce.
     * Full pages are cut to the module's content (from its style block to the
     * end of its last script), so core's layout is not judged here.
     */
    private function assertAllNonced($html, $label = '')
    {
        $at = strpos($html, 'Colours follow FreeScout');
        $this->assertNotFalse($at, $label . ' has the module styles');
        $from = strrpos(substr($html, 0, $at), '<style');
        $to = strrpos($html, '</script>');
        if (strpos($html, '<!DOCTYPE') !== false) {
            // The module's last script is the one after its own markup.
            $to = strpos($html, '</script>', strrpos($html, 'cf-ui'));
        }
        $html = substr($html, $from, $to - $from + 9);
        foreach (['script', 'style'] as $tag) {
            $this->assertGreaterThan(0, substr_count($html, '<' . $tag), $label . ' ' . $tag);
            $this->assertSame(substr_count($html, '<' . $tag), preg_match_all('/<' . $tag . '\s+nonce="[^"]+"/', $html), $label . ' ' . $tag);
        }
    }

    private function pages()
    {
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $conv = $this->incoming($mb, $cust);
        Households::create('Family', $cust, null);
        \Auth::login($this->makeUser(true));
        $pages = [];
        $pages['bar'] = ClientFilesController::barHtml($conv);
        // Each screen is its own page load.
        ClientFilesController::resetOnce();
        ob_start();
        \Eventy::action('customer.profile.extra', $cust, '');
        $pages['profile'] = ob_get_clean();
        $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');
        $pages['board'] = $this->ctl()->board(Request::create('/client-files', 'GET'))->render();
        $this->bindRequest(Request::create('/client-files/stages', 'GET'), 'clientfiles.stages');
        $pages['stages'] = $this->ctl()->stages()->render();
        $this->bindRequest(Request::create('/client-files/checklist', 'GET'), 'clientfiles.checklist');
        $pages['checklist'] = $this->ctl()->checklistDefaults()->render();
        return $pages;
    }

    public function test_every_inline_style_and_script_carries_the_nonce()
    {
        foreach ($this->pages() as $name => $html) {
            $this->assertAllNonced($html, $name);
        }
    }

    public function test_no_view_uses_browser_prompt_alert_or_confirm()
    {
        // Errors and questions are shown inline or in the toast, never in a browser dialog.
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../Resources/views'));
        $n = 0;
        foreach ($views as $path) {
            if (substr($path, -10) !== '.blade.php') {
                continue;
            }
            $n++;
            $src = file_get_contents($path);
            foreach (['prompt(', 'alert(', 'confirm('] as $call) {
                $this->assertDoesNotMatchRegularExpression('/(?<![\w.])' . preg_quote($call, '/') . '/', $src, basename($path) . ' uses ' . $call);
            }
        }
        $this->assertGreaterThanOrEqual(7, $n);
    }

    public function test_shared_styles_print_once_per_page()
    {
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $conv = $this->incoming($mb, $cust);
        \Auth::login($this->makeUser(true));

        $bar = ClientFilesController::barHtml($conv);
        ob_start();
        \Eventy::action('customer.profile.extra', $cust, $conv);
        $sidebar = ob_get_clean();

        $this->assertSame(1, substr_count($bar, '<style'));
        $this->assertSame(0, substr_count($sidebar, '<style'));
        $this->assertSame(0, substr_count($sidebar, '<script'));
        $this->assertSame(1, substr_count($bar, 'window.CfUi = (function'));
    }

    public function test_bar_item_controls_reflect_status_and_escape_names_in_attributes()
    {
        $mb = $this->makeMailbox();
        $conv = $this->incoming($mb, $this->makeCustomer());
        $file = ClientFile::fileFor($conv->id);
        Checklist::add($file, '"><img src=x onerror=alert(1)>', null);
        $item = \DB::table('cf_file_items')->where('file_id', $file->id)->where('name', 'T4 slips')->value('id');
        Checklist::setStatus($file, $item, Checklist::RECEIVED, null);
        \Auth::login($this->makeUser(true));

        $html = ClientFilesController::barHtml($conv);

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('data-name="&quot;&gt;&lt;img src=x', $html);
        $this->assertStringContainsString('aria-label="Remove &quot;&gt;&lt;img src=x', $html);
        $this->assertTrue((bool) preg_match('/<li class="cf-item is-received" data-item="' . $item . '".*?<\/li>/s', $html, $m));
        $this->assertMatchesRegularExpression('/data-status="received" aria-pressed="true"/', $m[0]);
        $this->assertMatchesRegularExpression('/data-status="outstanding" aria-pressed="false"/', $m[0]);
        $this->assertStringContainsString('1 of 5 received', $html);
        $this->assertStringContainsString('Stage 1 of', $html);
    }

    public function test_bar_owner_chip_and_household_are_escaped()
    {
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $conv = $this->incoming($mb, $cust);
        Households::create('<b>Kin</b>', $cust, null);
        $owner = $this->makeUser(true);
        \DB::table('users')->where('id', $owner->id)->update(['first_name' => '<i>Ola</i>']);
        $file = ClientFile::fileFor($conv->id);
        $file->owner_user_id = $owner->id;
        $file->save();
        \Auth::login($this->makeUser(true));

        $html = ClientFilesController::barHtml($conv);

        $this->assertStringContainsString('&lt;b&gt;Kin&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;i&gt;Ola&lt;/i&gt;', $html);
        $this->assertStringNotContainsString('<b>Kin', $html);
        $this->assertStringNotContainsString('<i>Ola', $html);
        $this->assertStringContainsString('cf-take', $html);
    }

    public function test_initials()
    {
        $this->assertSame('II', ClientFilesController::initials('Ivy Intake'));
        $this->assertSame('AB', ClientFilesController::initials('  anne  maria  bo '));
        $this->assertSame('É', ClientFilesController::initials('élise'));
        $this->assertSame('?', ClientFilesController::initials(''));
    }

    public function test_board_days_in_stage_warms_at_three_and_five_days()
    {
        $mb = $this->makeMailbox();
        $files = [];
        foreach ([1 => 'neutral', 3 => 'amber', 6 => 'red'] as $days => $tone) {
            $f = ClientFile::fileFor($this->incoming($mb, $this->makeCustomer())->id);
            \DB::table('cf_files')->where('id', $f->id)->update(['stage_changed_at' => now()->subDays($days)]);
            $files[$tone] = $f->id;
        }
        \Auth::login($this->makeUser(true));
        $this->bindRequest(Request::create('/client-files', 'GET'), 'clientfiles.board');

        $html = $this->ctl()->board(Request::create('/client-files', 'GET'))->render();

        foreach ($files as $tone => $id) {
            $this->assertTrue((bool) preg_match('/data-file="' . $id . '">(.*?)<\/li>/s', $html, $m));
            $this->assertMatchesRegularExpression('/cf-chip-' . $tone . ' cf-card-days/', $m[1]);
        }
    }

    public function test_stage_editor_guards_delete_of_a_stage_in_use()
    {
        $mb = $this->makeMailbox();
        $this->incoming($mb, $this->makeCustomer());
        \Auth::login($this->makeUser(true));
        $first = Stage::first_stage();
        $this->bindRequest(Request::create('/client-files/stages', 'GET'), 'clientfiles.stages');

        $html = $this->ctl()->stages()->render();

        // The first stage holds a file: no delete box for it, and it says why.
        $this->assertTrue((bool) preg_match('/name="stages\[0\]\[id\]" value="' . $first->id . '"(.*?)cf-stage-row/s', $html, $m));
        $this->assertStringNotContainsString('stages[0][delete]', $m[1]);
        $this->assertStringContainsString('so it cannot be deleted', $m[1]);
        $this->assertStringContainsString('stages[1][delete]', $html);
    }

    public function test_refused_delete_is_reported_in_the_flash_escaped()
    {
        $mb = $this->makeMailbox();
        $this->incoming($mb, $this->makeCustomer());
        \Auth::login($this->makeUser(true));
        $first = Stage::first_stage();
        $first->name = '<b>Start</b>';
        $first->save();
        $rows = [];
        foreach (Stage::ordered() as $i => $s) {
            $rows[$i] = ['id' => $s->id, 'name' => $s->name, 'assign_mode' => $s->mode(), 'owner_user_id' => $s->owner_user_id, 'is_final' => $s->is_final, 'users' => ['']];
        }
        $rows[0]['delete'] = '1';

        $this->ctl()->saveStages(Request::create('/', 'POST', ['stages' => $rows]));

        $this->assertNotNull(Stage::find($first->id));
        $flash = session('flash_warning_floating');
        $this->assertStringContainsString('&quot;&lt;b&gt;Start&lt;/b&gt;&quot; was not deleted because files are at that stage', $flash);
        $this->assertStringNotContainsString('<b>', $flash);
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use App\User;
use Modules\Reports\Tests\FileReportsTestCase;

/**
 * Due dates: groups, the urgent list, and above all who sees which files.
 * Non-admins must see exactly the files Client Files lets them open.
 */
class DueDatesTest extends FileReportsTestCase
{
    private $a;
    private $b;
    private $alice;
    private $rita;
    private $otto;
    private $f = [];

    /** Today is 2026-06-15. */
    private function fixture()
    {
        $this->stages();
        $this->a = $this->makeMailbox();
        $this->b = $this->makeMailbox();
        $this->alice = $this->agent([$this->a], 'Alice');
        $this->otto = $this->agent([$this->a], 'Otto');
        $this->rita = $this->agent([$this->a], 'Rita');
        $this->rita->addPermission(User::PERM_ONLY_ASSIGNED_TICKETS);
        $this->rita = $this->rita->fresh();
        $hidden = \App\Customer::create('secret@example.test', ['first_name' => 'Hidden', 'last_name' => 'Client']);

        $conv = function ($mb, array $o = []) {
            $id = $this->conv($mb, '2026-06-01 09:00:00', $o);
            if (isset($o['created_by'])) {
                \DB::table('conversations')->where('id', $id)->update(['created_by_user_id' => $o['created_by']]);
            }
            return $id;
        };
        $f = &$this->f;
        $f['A1'] = $this->file('Intake', ['due' => '2026-06-10', 'label' => 'Alpha', 'owner' => $this->rita]);
        $this->link($f['A1'], $conv($this->a, ['user_id' => $this->rita->id]));
        $f['A2'] = $this->file('Prep', ['due' => '2026-06-15', 'label' => 'Today file']);
        $this->link($f['A2'], $conv($this->a, ['user_id' => $this->otto->id]));
        $f['A3'] = $this->file('Prep', ['due' => '2026-07-01', 'label' => 'Rita started']);
        $this->link($f['A3'], $conv($this->a, ['user_id' => $this->otto->id, 'created_by' => $this->rita->id]));
        $f['AB'] = $this->file('Review', ['due' => '2026-06-12', 'label' => 'Two mailboxes']);
        $this->link($f['AB'], $conv($this->a));
        $this->link($f['AB'], $conv($this->b));
        $f['B'] = $this->file('Review', ['due' => '2026-06-20', 'label' => 'Secret file', 'customer' => $hidden]);
        $this->link($f['B'], $conv($this->b, ['customer' => $hidden]));
        $f['none'] = $this->file('Intake', ['label' => 'No conversations']);
        $f['later'] = $this->file('Review', ['due' => '2026-08-01', 'label' => 'Far away']);
        $this->link($f['later'], $conv($this->a));
        $closed = $this->file('Prep', ['due' => '2026-06-01', 'closed_at' => '2026-06-02 00:00:00']);
        $this->link($closed, $conv($this->a));
        $final = $this->file('Complete', ['due' => '2026-06-01']);
        $this->link($final, $conv($this->a));
    }

    private function dd($user, array $q = [])
    {
        return $this->svc->dueDates($this->filters($user, $q), $user);
    }

    private function counts($r)
    {
        $out = [];
        foreach ($r['stages'] as $s) {
            $out[$s['stage']] = array_values($s['counts']);
        }
        return $out;
    }

    public function test_admin_sees_every_open_file_in_the_right_group()
    {
        $this->fixture();
        $r = $this->dd($this->admin());
        $this->assertSame(['late' => 2, 'week' => 2, 'month' => 1, 'later' => 1, 'none' => 1], $r['totals']);
        $this->assertSame(7, $r['open_files']);
        $this->assertSame([
            'Intake' => [1, 0, 0, 0, 1],
            'Prep' => [0, 1, 1, 0, 0],
            'Review' => [1, 1, 0, 1, 0],
        ], $this->counts($r));
        $this->assertSame('2026-06-15', $r['today']);
        $this->assertFalse($r['scoped']);
    }

    public function test_urgent_list_is_ordered_by_due_date_with_days_left()
    {
        $this->fixture();
        $u = $this->dd($this->admin())['urgent'];
        $this->assertSame(['Alpha', 'Two mailboxes', 'Today file', 'Secret file', 'Rita started', 'Far away'], array_column($u, 'label'));
        $this->assertSame([-5, -3, 0, 5, 16, 47], array_column($u, 'days'));
        $this->assertSame(['late', 'late', 'week', 'week', 'month', 'later'], array_column($u, 'bucket'));
        $this->assertSame('Rita Test', $u[0]['owner']);
        $this->assertSame('', $u[1]['owner']);
        $this->assertSame('Intake', $u[0]['stage']);
    }

    public function test_urgent_list_stops_at_25()
    {
        $this->stages();
        foreach (range(1, 30) as $i) {
            $this->file('Prep', ['due' => sprintf('2026-07-%02d', $i), 'label' => 'F' . $i]);
        }
        $u = $this->dd($this->admin())['urgent'];
        $this->assertCount(25, $u);
        $this->assertSame('F1', $u[0]['label']);
        $this->assertSame('F25', $u[24]['label']);
    }

    public function test_agent_sees_only_files_whose_conversations_are_all_in_their_mailboxes()
    {
        $this->fixture();
        $r = $this->dd($this->alice);
        $this->assertTrue($r['scoped']);
        $this->assertSame(['late' => 1, 'week' => 1, 'month' => 1, 'later' => 1, 'none' => 0], $r['totals']);
        $this->assertEqualsCanonicalizing([$this->f['A1'], $this->f['A2'], $this->f['A3'], $this->f['later']], array_column($r['urgent'], 'file_id'));
    }

    public function test_restricted_user_sees_only_files_with_their_own_conversations()
    {
        $this->fixture();
        $r = $this->dd($this->rita);
        $this->assertSame(['late' => 1, 'week' => 0, 'month' => 1, 'later' => 0, 'none' => 0], $r['totals']);
        $this->assertSame(['Alpha', 'Rita started'], array_column($r['urgent'], 'label'));
    }

    public function test_counted_files_match_client_files_own_access_check_for_every_user()
    {
        $this->fixture();
        if (!class_exists('Modules\ClientFiles\Entities\ClientFile')) {
            $this->markTestSkipped('Client Files code is not loaded.');
        }
        $open = \DB::table('cf_files')->whereNull('closed_at')->whereNotIn('stage_id', [$this->st['Complete']])->pluck('id');
        foreach ([$this->admin(), $this->alice, $this->rita, $this->otto, $this->agent([$this->b], 'Bea'), $this->agent([], 'Nobody')] as $u) {
            $expected = $open->filter(function ($id) use ($u) {
                return \Modules\ClientFiles\Services\FileService::canAccess(\Modules\ClientFiles\Entities\ClientFile::find($id), $u);
            })->count();
            $this->assertSame($expected, $this->dd($u)['open_files'], $u->first_name);
        }
    }

    public function test_mailbox_filter_narrows_for_admins_and_cannot_widen_for_agents()
    {
        $this->fixture();
        $admin = $this->admin();
        $r = $this->dd($admin, ['mailbox' => (string) $this->b->id]);
        $this->assertSame(['Two mailboxes', 'Secret file'], array_column($r['urgent'], 'label'));
        $this->assertSame(2, $r['open_files']);

        $r = $this->dd($this->alice, ['mailbox' => (string) $this->b->id]);
        $this->assertNotContains('Secret file', array_column($r['urgent'], 'label'));
        $this->assertSame(4, $r['open_files']);
    }

    public function test_user_without_mailboxes_sees_nothing()
    {
        $this->fixture();
        $r = $this->dd($this->agent([], 'Nobody'));
        $this->assertSame(0, $r['open_files']);
        $this->assertSame([], $r['urgent']);
    }

    public function test_agent_page_and_csv_leak_nothing()
    {
        $this->fixture();
        \Auth::login($this->alice);
        $view = $this->ctl()->show($this->get(['mailbox' => (string) $this->b->id]), 'duedates');
        $this->assertSame(['volume', 'response', 'customers', 'duedates'], array_keys($view->getData()['tabs']));
        $html = $view->render();
        foreach (['Hidden Client', 'secret@example.test', 'Secret file', 'Two mailboxes', 'No conversations'] as $s) {
            $this->assertStringNotContainsString($s, $html);
        }
        $this->assertStringContainsString('Only files you can open are counted', $html);
        $this->assertStringNotContainsString('>' . e($this->b->name) . '<', $html);

        foreach (['', 'urgent'] as $part) {
            $csv = $this->csvBody($this->ctl()->csv($this->get(['part' => $part, 'mailbox' => (string) $this->b->id]), 'duedates'));
            $this->assertStringNotContainsString('Secret', $csv, $part);
            $this->assertStringNotContainsString('Hidden', $csv, $part);
            $this->assertStringNotContainsString('Two mailboxes', $csv, $part);
        }

        \Auth::login($this->rita);
        $html = $this->ctl()->show($this->get(), 'duedates')->render();
        $this->assertStringNotContainsString('Today file', $html);
        $this->assertStringContainsString('conversations assigned to you or started by you', $html);
    }

    public function test_csv_by_stage_and_urgent_files()
    {
        $this->fixture();
        \Auth::login($this->admin());
        $this->assertSame([
            'Stage,Late,Due in 7 days,Due in 8 to 30 days,Later,No due date,Total',
            'Intake,1,0,0,0,1,2',
            'Prep,0,1,1,0,0,2',
            'Review,1,1,0,1,0,3',
        ], $this->csvLines($this->ctl()->csv($this->get(), 'duedates')));

        $res = $this->ctl()->csv($this->get(['part' => 'urgent']), 'duedates');
        $this->assertSame('attachment; filename="report-due-dates-urgent-2026-06-15.csv"', $res->headers->get('Content-Disposition'));
        $lines = $this->csvLines($res);
        $this->assertSame('File,Client,Stage,Owner,Due date,Days left,Status', $lines[0]);
        $this->assertStringStartsWith('Alpha,', $lines[1]);
        $this->assertStringEndsWith(',Intake,Rita Test,2026-06-10,-5,5 days late', $lines[1]);
        $this->assertStringEndsWith(',2026-06-15,0,Due today', $lines[3]);
        $this->assertStringEndsWith(',2026-06-20,5,Due in 5 days', $lines[4]);
    }

    public function test_csv_neutralises_formulas_in_labels_and_names()
    {
        $this->stages();
        $c = \App\Customer::create('f@example.test', ['first_name' => '@SUM(1)', 'last_name' => '']);
        $this->file('Prep', ['due' => '2026-06-14', 'label' => '=HYPERLINK("http://bad","x")', 'customer' => $c]);
        \Auth::login($this->admin());
        $lines = $this->csvLines($this->ctl()->csv($this->get(['part' => 'urgent']), 'duedates'));
        $this->assertStringStartsWith('"\'=HYPERLINK(""http://bad"",""x"")",\'@SUM(1),Prep,,2026-06-14,-1,1 day late', $lines[1]);
    }

    public function test_page_escapes_and_shows_chips_with_words()
    {
        $this->stages();
        $c = $this->makeCustomer();
        \DB::table('customers')->where('id', $c->id)->update(['first_name' => '<script>alert(1)</script>', 'last_name' => '']);
        $this->file('Prep', ['due' => '2026-06-10', 'label' => '<b>Bold</b>', 'customer' => \App\Customer::find($c->id)]);
        $this->file('Review', ['due' => '2026-06-15', 'label' => 'Due now']);
        $this->file('Review', ['due' => '2026-07-30', 'label' => 'Not soon']);
        \Auth::login($this->admin());
        $html = $this->ctl()->show($this->get(), 'duedates')->render();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<b>Bold</b>', $html);
        $this->assertMatchesRegularExpression('#rp-chip-danger"><i class="glyphicon glyphicon-warning-sign"[^>]*></i>5 days late<#', $html);
        $this->assertMatchesRegularExpression('#rp-chip-warn"><i[^>]*></i>Due today<#', $html);
        $this->assertStringContainsString('rp-chip-neutral">Due in 45 days<', $html);
        $this->assertStringContainsString('title="Late: 1"', $html);
        $this->assertStringContainsString('today is Monday, June 15, 2026', $html);
    }

    public function test_empty_states()
    {
        $this->stages();
        \Auth::login($this->admin());
        $html = $this->ctl()->show($this->get(), 'duedates')->render();
        $this->assertStringContainsString('No open files', $html);
        $this->assertStringContainsString('No due dates set', $html);

        $this->file('Prep');
        $html = $this->ctl()->show($this->get(), 'duedates')->render();
        $this->assertStringNotContainsString('No open files', $html);
        $this->assertStringContainsString('No due dates set', $html);
    }

    public function test_without_client_files_access_rule_non_admins_see_nothing()
    {
        $this->fixture();
        $this->svc->setFileAccessRuleAvailable(false);
        $r = $this->dd($this->alice);
        $this->assertSame(['missing' => ['Modules\\ClientFiles\\Services\\FileService']], $r);
        $this->assertSame(7, $this->dd($this->admin())['open_files'], 'admins do not need the rule');
        \Auth::login($this->alice);
        $this->assertSame(404, $this->status(function () {
            $this->ctl()->csv($this->get(), 'duedates');
        }));
    }

    public function test_missing_due_date_or_link_table_shows_what_is_needed()
    {
        $this->stages();
        $admin = $this->admin();
        $this->svc->setClientFilesColumns([
            'cf_files' => $this->columnsWithout('cf_files', ['cf_files.due_date']),
            'cf_stages' => \Schema::getColumnListing('cf_stages'),
        ]);
        $r = null;
        $sql = $this->sql(function () use (&$r, $admin) {
            $r = $this->dd($admin);
        });
        $this->assertSame(['missing' => ['cf_files.due_date']], $r);
        $this->assertStringNotContainsString('due_date', $sql);
        \Auth::login($admin);
        $html = $this->ctl()->show($this->get(), 'duedates')->render();
        $this->assertStringContainsString('<code>cf_files.due_date</code>', $html);

        $this->svc->setClientFilesColumns(null);
        $this->svc->setTableAvailable('cf_file_conversations', false);
        $this->assertSame(['missing' => ['cf_file_conversations (table)']], $this->dd($admin));
    }

    public function test_client_files_not_installed()
    {
        $this->svc->setClientFilesAvailable(false);
        $u = $this->agent([$this->makeMailbox()]);
        $this->assertNull($this->dd($u));
        \Auth::login($u);
        $this->assertStringContainsString('Client Files module is not installed', $this->ctl()->show($this->get(), 'duedates')->render());
    }

    public function test_prefix_safe_twin_gives_exactly_the_files_of_client_files_own_scope()
    {
        $this->fixture();
        $reports = new \Modules\Reports\Services\FileReports($this->svc);
        foreach ([$this->alice, $this->rita, $this->otto, $this->agent([$this->b], 'Bea'), $this->agent([], 'Nobody'), $this->admin()] as $u) {
            $own = $reports->scopeAccessible(\DB::table('cf_files'), $u, false)->orderBy('cf_files.id')->pluck('cf_files.id')->all();
            $twin = $reports->scopeAccessible(\DB::table('cf_files'), $u, true)->orderBy('cf_files.id')->pluck('cf_files.id')->all();
            $this->assertSame($own, $twin, $u->first_name);
        }
        $this->assertSame([$this->f['A1'], $this->f['A3']], $reports->scopeAccessible(\DB::table('cf_files'), $this->rita, true)->orderBy('cf_files.id')->pluck('cf_files.id')->all());
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\FileReportsTestCase;

/**
 * Capacity by person: right-now counts per owner, period counts from the
 * stage history, the Unassigned row and the peak weeks chart.
 */
class CapacityTest extends FileReportsTestCase
{
    const Q = ['preset' => 'custom', 'from' => '2026-06-01', 'to' => '2026-06-14'];

    private $ann;
    private $bob;

    /** Now is Monday 2026-06-15 12:00 UTC, so today is 2026-06-15. */
    private function fixture()
    {
        $this->stages();
        $this->ann = $this->makeUser(false, 'Ann');
        $this->bob = $this->makeUser(false, 'Bob');
        $a = $this->ann;
        $b = $this->bob;

        // Right now.
        $this->file('Prep', ['owner' => $a, 'due' => '2026-06-14', 'changed_at' => '2026-06-10 12:00:00']);   // late, 5 d
        $this->file('Review', ['owner' => $a, 'due' => '2026-06-15', 'changed_at' => '2026-06-13 12:00:00']); // due today: soon, not late, 2 d
        $this->file('Intake', ['owner' => $a, 'due' => '2026-06-22', 'changed_at' => '2026-06-14 12:00:00']); // 7 days: soon, 1 d
        $this->file('Intake', ['owner' => $a, 'due' => '2026-06-23', 'changed_at' => '2026-06-15 12:00:00']); // 8 days: neither, 0 d
        $this->file('Prep', ['owner' => $b, 'changed_at' => '2026-06-05 12:00:00']);                            // no due date, 10 d
        $this->file('Complete', ['owner' => $b, 'due' => '2026-06-01']);                                        // final stage: not open
        $this->file('Prep', ['owner' => $b, 'due' => '2026-06-01', 'closed_at' => '2026-06-02 00:00:00']);     // closed: not open
        $this->file('Intake', ['due' => '2026-06-10', 'changed_at' => '2026-06-12 12:00:00']);                 // unassigned, late, 3 d

        // The period.
        $h1 = $this->file('Complete');
        $this->visit($h1, 'Intake', '2026-06-01 00:00:00', '2026-06-03 00:00:00', $a);   // Ann 2 d
        $this->visit($h1, 'Prep', '2026-06-03 00:00:00', '2026-06-08 00:00:00', $b);     // Bob 5 d, hands it to Complete
        $this->visit($h1, 'Complete', '2026-06-08 00:00:00');
        $h2 = $this->file('Review', ['closed_at' => '2026-06-14 00:00:00']);
        $this->visit($h2, 'Intake', '2026-06-02 00:00:00', '2026-06-03 00:00:00', $a);   // Ann 1 d
        $this->visit($h2, 'Prep', '2026-06-03 00:00:00', '2026-06-04 00:00:00');         // nobody 1 d, hands it to Complete
        $this->visit($h2, 'Complete', '2026-06-04 00:00:00', '2026-06-06 00:00:00', $a); // final stage: not a stage Ann handled
        $h3 = $this->file('Prep', ['closed_at' => '2026-06-14 00:00:00']);
        $this->visit($h3, 'Intake', '2026-05-25 00:00:00', '2026-06-05 00:00:00', $a);   // Ann 11 d, left in the period
        $this->visit($h3, 'Prep', '2026-06-05 00:00:00');
        $h4 = $this->file('Prep', ['closed_at' => '2026-06-14 00:00:00']);
        $this->visit($h4, 'Intake', '2026-05-01 00:00:00', '2026-05-10 00:00:00', $b);   // left before the period
    }

    private function byUser($data)
    {
        $out = [];
        foreach (array_merge($data['rows'], [$data['unassigned']]) as $r) {
            $out[$r['user_id'] === null ? 'none' : $r['user_id']] = [
                $r['open'], $r['late'], $r['due_soon'], $r['avg_stage_days'], $r['completed'], $r['stages_done'], $r['median_stage_days'],
            ];
        }
        return $out;
    }

    public function test_exact_numbers_per_person_and_unassigned()
    {
        $this->fixture();
        $r = $this->svc->capacity($this->range($this->admin(), '2026-06-01', '2026-06-14'));
        $rows = $this->byUser($r);
        $this->assertSame([4, 1, 2, 2.0, 0, 3, 2.0], $rows[$this->ann->id]);
        $this->assertSame([1, 0, 0, 10.0, 1, 1, 5.0], $rows[$this->bob->id]);
        $this->assertSame([1, 1, 0, 3.0, 1, 1, 1.0], $rows['none']);
        $this->assertSame(['open' => 6, 'late' => 2, 'due_soon' => 2, 'completed' => 2], $r['totals']);
        $this->assertNull($r['unassigned']['user_id']);
        $this->assertSame('Unassigned', $r['unassigned']['name']);
    }

    public function test_people_with_nothing_still_get_a_row_and_unassigned_is_always_there()
    {
        $this->stages();
        $idle = $this->makeUser(false, 'Ida');
        $r = $this->svc->capacity($this->range($this->admin(), '2026-06-01', '2026-06-14'));
        $rows = $this->byUser($r);
        $this->assertSame([0, 0, 0, null, 0, 0, null], $rows[$idle->id]);
        $this->assertSame([0, 0, 0, null, 0, 0, null], $rows['none']);
        $this->assertTrue($r['history_empty']);
    }

    public function test_late_boundary_follows_the_viewers_day()
    {
        $this->stages();
        $u = $this->makeUser(false, 'Lee');
        $this->file('Prep', ['owner' => $u, 'due' => '2026-06-15']);
        // 12:00 UTC on June 15 is still June 15 in Edmonton (06:00) but June 16 in Auckland (00:00).
        $viewer = $this->admin();
        $viewer->timezone = 'Pacific/Auckland';
        $viewer->save();
        $rows = $this->byUser($this->svc->capacity($this->range($viewer, '2026-06-01', '2026-06-14')));
        $this->assertSame([1, 1, 0], array_slice($rows[$u->id], 0, 3));
        $viewer->timezone = 'America/Edmonton';
        $viewer->save();
        $rows = $this->byUser($this->svc->capacity($this->range($viewer, '2026-06-01', '2026-06-14')));
        $this->assertSame([1, 0, 1], array_slice($rows[$u->id], 0, 3));
    }

    private function peakFixture()
    {
        $this->stages();
        $f = [];
        foreach (range(1, 6) as $i) {
            $f[$i] = $this->file('Prep');
        }
        $this->visit($f[1], 'Prep', '2026-05-19 10:00:00', '2026-05-19 11:00:00'); // before the period
        $this->visit($f[2], 'Prep', '2026-05-21 10:00:00');                         // week of May 18
        $this->visit($f[3], 'Prep', '2026-06-02 10:00:00', '2026-06-03 10:00:00'); // week of June 1
        $this->visit($f[3], 'Review', '2026-06-03 10:00:00', '2026-06-05 10:00:00');
        $this->visit($f[3], 'Prep', '2026-06-05 10:00:00');                         // same file, same week: once
        $this->visit($f[4], 'Prep', '2026-06-03 10:00:00');
        $this->visit($f[5], 'Prep', '2026-06-04 10:00:00');
        $this->visit($f[6], 'Prep', '2026-06-09 10:00:00');                         // week of June 8
    }

    private function weeks($r)
    {
        return array_column($r['peak']['weeks'], 'files', 'start');
    }

    public function test_peak_weeks_count_files_entering_prep_per_monday_week()
    {
        $this->peakFixture();
        $r = $this->svc->capacity($this->range($this->admin(), '2026-05-20', '2026-06-14'));
        $this->assertSame('Prep', $r['peak']['stage']['name']);
        $this->assertSame(['2026-05-18' => 1, '2026-05-25' => 0, '2026-06-01' => 3, '2026-06-08' => 1], $this->weeks($r));
        $this->assertSame('2026-06-01', $r['peak']['peak']['start']);
        $this->assertSame(5, $r['peak']['total']);
    }

    public function test_peak_weeks_stage_can_be_picked_and_bad_values_fall_back()
    {
        $this->peakFixture();
        $admin = $this->admin();
        $q = ['preset' => 'custom', 'from' => '2026-05-20', 'to' => '2026-06-14'];
        $r = $this->svc->capacity($this->filters($admin, $q + ['stage' => (string) $this->st['Review']]));
        $this->assertSame(['2026-05-18' => 0, '2026-05-25' => 0, '2026-06-01' => 1, '2026-06-08' => 0], $this->weeks($r));
        foreach (['999999', ['1'], '-3', 'abc'] as $bad) {
            $r = $this->svc->capacity($this->filters($admin, $q + ['stage' => $bad]));
            $this->assertSame('Prep', $r['peak']['stage']['name']);
        }
    }

    public function test_peak_weeks_follow_the_viewers_timezone()
    {
        $this->stages();
        $this->visit($this->file('Prep'), 'Prep', '2026-06-08 03:00:00'); // Sunday June 7, 21:00 in Edmonton
        $viewer = $this->admin();
        $viewer->timezone = 'America/Edmonton';
        $viewer->save();
        $r = $this->svc->capacity($this->range($viewer, '2026-06-01', '2026-06-14'));
        $this->assertSame(['2026-06-01' => 1, '2026-06-08' => 0], $this->weeks($r));
    }

    public function test_without_a_prep_stage_the_first_working_stage_is_used()
    {
        $this->stages(['Done' => 1, 'Start' => 0, 'Middle' => 0]);
        $this->assertSame('Start', $this->svc->capacity($this->range($this->admin(), '2026-06-01', '2026-06-14'))['peak']['stage']['name']);
    }

    public function test_csv_people_and_weeks()
    {
        $this->fixture();
        \Auth::login($this->admin());
        $lines = $this->csvLines($this->ctl()->csv($this->get(self::Q), 'capacity'));
        $this->assertSame('Person,Email,Open files,Late,Due within 7 days,Average days in current stage,Files completed,Stages finished,Median days per stage', $lines[0]);
        $this->assertContains('Ann Test,' . $this->ann->email . ',4,1,2,2,0,3,2', $lines);
        $this->assertContains('Bob Test,' . $this->bob->email . ',1,0,0,10,1,1,5', $lines);
        $this->assertSame('Unassigned,,1,1,0,3,1,1,1', end($lines));

        $res = $this->ctl()->csv($this->get(self::Q + ['part' => 'weeks']), 'capacity');
        $this->assertStringContainsString('report-peak-weeks-2026-06-01-to-2026-06-14.csv', $res->headers->get('Content-Disposition'));
        $this->assertSame(['Week starting,Files entering Prep', '2026-06-01,3', '2026-06-08,0'], $this->csvLines($res));
    }

    public function test_page_shows_chips_bars_and_the_peak_chart()
    {
        $this->fixture();
        \Auth::login($this->admin());
        $html = $this->ctl()->show($this->get(self::Q), 'capacity')->render();
        $this->assertMatchesRegularExpression('#rp-chip-danger"><i[^>]*glyphicon-warning-sign[^>]*></i>1 late<#', $html);
        $this->assertStringContainsString('>2 due soon<', $html);
        $this->assertStringContainsString('Peak weeks: files entering Prep', $html);
        $this->assertStringContainsString('aria-labelledby="rp-peak-chart-title rp-peak-chart-desc"', $html);
        $this->assertStringContainsString('Peak: 3', $html);
        $this->assertStringContainsString('id="rp-stage"', $html);
        $this->assertMatchesRegularExpression('#<tr class="rp-unassigned">#', $html);
        $this->assertStringContainsString('Download capacity (CSV)', $html);
    }

    public function test_missing_due_date_column_shows_what_is_needed()
    {
        $this->stages();
        $this->svc->setClientFilesColumns([
            'cf_files' => $this->columnsWithout('cf_files', ['cf_files.due_date']),
            'cf_stages' => \Schema::getColumnListing('cf_stages'),
        ]);
        $admin = $this->admin();
        $r = null;
        $sql = $this->sql(function () use (&$r, $admin) {
            $r = $this->svc->capacity($this->range($admin, '2026-06-01', '2026-06-14'));
        });
        $this->assertSame(['missing' => ['cf_files.due_date']], $r);
        $this->assertStringNotContainsString('cf_', $sql);
        \Auth::login($admin);
        $this->assertStringContainsString('<code>cf_files.due_date</code>', $this->ctl()->show($this->get(self::Q), 'capacity')->render());
        $this->assertSame(404, $this->status(function () {
            $this->ctl()->csv($this->get(self::Q), 'capacity');
        }));
    }

    public function test_missing_history_table()
    {
        $this->stages();
        $this->svc->setTableAvailable('cf_stage_history', false);
        $this->assertSame(['missing' => ['cf_stage_history (table)']], $this->svc->capacity($this->range($this->admin(), '2026-06-01', '2026-06-14')));
    }

    public function test_history_without_owner_column_keeps_the_right_now_columns()
    {
        $this->fixture();
        $this->svc->setTableColumns('cf_stage_history', $this->columnsWithout('cf_stage_history', ['cf_stage_history.owner_user_id']));
        $admin = $this->admin();
        $r = null;
        $sql = $this->sql(function () use (&$r, $admin) {
            $r = $this->svc->capacity($this->range($admin, '2026-06-01', '2026-06-14'));
        });
        $this->assertStringNotContainsString('`h`.`owner_user_id`', $sql);
        $this->assertFalse($r['has_history_owner']);
        $this->assertSame([4, 1, 2, 2.0, null, null, null], $this->byUser($r)[$this->ann->id]);
        $this->assertSame(2, $r['totals']['completed'], 'completed files are still counted in total');
        \Auth::login($admin);
        $this->assertStringContainsString('cf_stage_history.owner_user_id is missing', $this->ctl()->show($this->get(self::Q), 'capacity')->render());
    }

    public function test_tied_peak_weeks_are_all_marked_and_named_as_a_tie()
    {
        $this->stages();
        $this->visit($this->file('Prep'), 'Prep', '2026-06-02 10:00:00');
        $this->visit($this->file('Prep'), 'Prep', '2026-06-09 10:00:00');
        \Auth::login($this->admin());
        $view = $this->ctl()->show($this->get(self::Q), 'capacity');
        $this->assertSame(2, $view->getData()['data']['peak']['peak_weeks']);
        $html = $view->render();
        $this->assertStringContainsString('2 files entered Prep in this period. 2 weeks tied as the busiest, with 1 file each; the first started June 1, 2026.', $html);
        $this->assertSame(2, substr_count($html, 'Peak: 1'));
    }
}

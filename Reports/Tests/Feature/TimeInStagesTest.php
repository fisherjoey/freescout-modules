<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\FileReportsTestCase;

/**
 * Time in stages: exact numbers from real history rows, empty states,
 * missing tables and columns, CSV, escaping and the admin gate.
 */
class TimeInStagesTest extends FileReportsTestCase
{
    const Q = ['preset' => 'custom', 'from' => '2026-06-01', 'to' => '2026-06-14'];

    /** See the comments for the expected numbers. Now is 2026-06-15 12:00. */
    private function fixture()
    {
        $this->stages();
        $f1 = $this->file('Complete');
        $this->visit($f1, 'Intake', '2026-06-01 00:00:00', '2026-06-03 00:00:00');   // 2 d
        $this->visit($f1, 'Prep', '2026-06-03 00:00:00', '2026-06-07 00:00:00');     // 4 d
        $this->visit($f1, 'Review', '2026-06-07 00:00:00', '2026-06-08 00:00:00');   // 1 d
        $this->visit($f1, 'Complete', '2026-06-08 00:00:00');                         // completed: 7 d in total

        $f2 = $this->file('Review');                                                  // back and forth
        $this->visit($f2, 'Intake', '2026-06-02 00:00:00', '2026-06-03 00:00:00');   // 1 d
        $this->visit($f2, 'Prep', '2026-06-03 00:00:00', '2026-06-04 00:00:00');     // 1 d
        $this->visit($f2, 'Review', '2026-06-04 00:00:00', '2026-06-05 00:00:00');   // 1 d
        $this->visit($f2, 'Prep', '2026-06-05 00:00:00', '2026-06-11 00:00:00');     // 6 d, a second Prep visit
        $this->visit($f2, 'Review', '2026-06-11 00:00:00');                           // open, 4.5 d so far

        $f3 = $this->file('Review');
        $this->visit($f3, 'Intake', '2026-05-20 00:00:00', '2026-06-02 00:00:00');   // entered before the period: not counted
        $this->visit($f3, 'Prep', '2026-06-02 00:00:00', '2026-06-12 00:00:00');     // 10 d
        $this->visit($f3, 'Review', '2026-06-12 00:00:00');                           // open, 3.5 d so far

        $f4 = $this->file('Intake');                                                  // never completed
        $this->visit($f4, 'Intake', '2026-06-10 00:00:00');                           // open, 5.5 d so far

        $f5 = $this->file('Complete');                                                // all before the period
        $this->visit($f5, 'Intake', '2026-05-01 00:00:00', '2026-05-02 00:00:00');
        $this->visit($f5, 'Complete', '2026-05-02 00:00:00');
    }

    private function rows($r)
    {
        $out = [];
        foreach ($r['stages'] as $s) {
            $out[$s['stage']] = [$s['visits'], $s['median_days'], $s['p90_days'], $s['open'], $s['open_avg_days']];
        }
        return $out;
    }

    public function test_exact_medians_percentiles_and_open_visits_per_stage()
    {
        $this->fixture();
        $r = $this->svc->timeInStages($this->range($this->admin(), '2026-06-01', '2026-06-14'));
        $this->assertSame([
            'Intake' => [2, 1.5, 2.0, 1, 5.5],
            'Prep' => [4, 5.0, 10.0, 0, null],     // 1, 4, 6, 10: back-and-forth visits are separate
            'Review' => [2, 1.0, 1.0, 2, 4.0],     // open 4.5 and 3.5 are not in the median
        ], $this->rows($r));
        $this->assertSame($this->st['Prep'], $r['slowest']);
        $this->assertSame(8, $r['finished']);
        $this->assertSame(3, $r['open']);
        $this->assertSame(4.5, $r['open_avg_days']);
        $this->assertFalse($r['history_empty']);
    }

    public function test_files_completed_in_the_period_and_their_median_total_days()
    {
        $this->fixture();
        $r = $this->svc->timeInStages($this->range($this->admin(), '2026-06-01', '2026-06-14'));
        $this->assertSame(['files' => 1, 'median_days' => 7.0], $r['completed']);

        // A second file completed in the period: median of 7 and 21 days.
        $f6 = $this->file('Complete');
        $this->visit($f6, 'Intake', '2026-05-20 00:00:00', '2026-06-09 00:00:00');
        $this->visit($f6, 'Complete', '2026-06-10 00:00:00');
        $r = $this->svc->timeInStages($this->range($this->admin(), '2026-06-01', '2026-06-14'));
        $this->assertSame(['files' => 2, 'median_days' => 14.0], $r['completed']);
    }

    public function test_period_follows_entered_at()
    {
        $this->fixture();
        $r = $this->svc->timeInStages($this->range($this->admin(), '2026-06-05', '2026-06-14'));
        // Only visits entered from June 5: Prep 6 d (f2), Review open x2, Intake open (f4), Review f1? entered 06-07: 1 d.
        $this->assertSame([
            'Intake' => [0, null, null, 1, 5.5],
            'Prep' => [1, 6.0, 6.0, 0, null],
            'Review' => [1, 1.0, 1.0, 2, 4.0],
        ], $this->rows($r));
        $this->assertSame($this->st['Prep'], $r['slowest']);
        $this->assertSame(['files' => 1, 'median_days' => 7.0], $r['completed']);
    }

    public function test_final_stages_are_left_out_of_the_rows()
    {
        $this->fixture();
        $r = $this->svc->timeInStages($this->range($this->admin(), '2026-06-01', '2026-06-14'));
        $this->assertNotContains('Complete', array_column($r['stages'], 'stage'));
    }

    public function test_empty_history_shows_a_clear_empty_state()
    {
        $this->stages();
        $this->file('Intake');
        \Auth::login($this->admin());
        $view = $this->ctl()->show($this->get(self::Q), 'stages');
        $this->assertTrue($view->getData()['data']['history_empty']);
        $html = $view->render();
        $this->assertStringContainsString('No stage history yet', $html);
        $this->assertStringNotContainsString('id="rp-stage-chart"', $html);
        $this->assertStringContainsString('Not known yet', $html);
    }

    public function test_history_outside_the_period_says_so()
    {
        $this->fixture();
        \Auth::login($this->admin());
        $html = $this->ctl()->show($this->get(['preset' => 'custom', 'from' => '2026-04-01', 'to' => '2026-04-30']), 'stages')->render();
        $this->assertStringContainsString('No file entered a stage in this period', $html);
        $this->assertStringNotContainsString('No stage history yet', $html);
    }

    public function test_page_names_and_marks_the_slowest_stage_in_text()
    {
        $this->fixture();
        \Auth::login($this->admin());
        $html = $this->ctl()->show($this->get(self::Q), 'stages')->render();
        $this->assertStringContainsString('aria-labelledby="rp-stage-chart-title rp-stage-chart-desc"', $html);
        $this->assertStringContainsString('The slowest stage is Prep, with a median of 5 days.', $html);
        $this->assertMatchesRegularExpression('#class="rp-slow-label"[^>]*>Slowest stage<#', $html);
        $this->assertMatchesRegularExpression('#Prep\s*<span class="rp-chip rp-chip-slow"><i[^>]*></i>Slowest</span>#', $html);
        $this->assertStringContainsString('Intake: median 1.5 days, 90th percentile 2 days.', $html);
        $this->assertStringContainsString('Download time in stages (CSV)', $html);
    }

    public function test_csv_has_the_exact_numbers()
    {
        $this->fixture();
        \Auth::login($this->admin());
        $res = $this->ctl()->csv($this->get(self::Q), 'stages');
        $this->assertSame('attachment; filename="report-time-in-stages-2026-06-01-to-2026-06-14.csv"', $res->headers->get('Content-Disposition'));
        $this->assertSame([
            'Stage,Finished visits,Median days,90th percentile days,Still in stage,Average days so far,Slowest stage',
            'Intake,2,1.5,2,1,5.5,',
            'Prep,4,5,10,0,,Yes',
            'Review,2,1,1,2,4,',
        ], $this->csvLines($res));
    }

    public function test_stage_names_are_escaped_and_neutralised()
    {
        $this->stages(['<img src=x onerror=alert(1)>' => 0, '=cmd()' => 0, 'Done' => 1]);
        $f = $this->file('<img src=x onerror=alert(1)>');
        $this->visit($f, '<img src=x onerror=alert(1)>', '2026-06-02 00:00:00', '2026-06-04 00:00:00');
        $this->visit($f, '=cmd()', '2026-06-04 00:00:00', '2026-06-05 00:00:00');
        \Auth::login($this->admin());
        $html = $this->ctl()->show($this->get(self::Q), 'stages')->render();
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $lines = $this->csvLines($this->ctl()->csv($this->get(self::Q), 'stages'));
        $this->assertSame("'=cmd(),1,1,1,0,,", $lines[2]);
    }

    public function test_missing_history_table_shows_what_is_needed_and_never_queries_it()
    {
        $this->stages();
        $this->svc->setTableAvailable('cf_stage_history', false);
        $admin = $this->admin();
        $r = null;
        $sql = $this->sql(function () use (&$r, $admin) {
            $r = $this->svc->timeInStages($this->range($admin, '2026-06-01', '2026-06-14'));
        });
        $this->assertSame(['missing' => ['cf_stage_history (table)']], $r);
        $this->assertStringNotContainsString('cf_stage_history', $sql);

        \Auth::login($admin);
        $html = $this->ctl()->show($this->get(self::Q), 'stages')->render();
        $this->assertStringContainsString('This report cannot be shown yet', $html);
        $this->assertStringContainsString('<code>cf_stage_history (table)</code>', $html);
        $this->assertSame(404, $this->status(function () {
            $this->ctl()->csv($this->get(self::Q), 'stages');
        }));
    }

    public function test_missing_history_or_stage_columns_are_named()
    {
        $this->stages();
        $this->svc->setTableColumns('cf_stage_history', $this->columnsWithout('cf_stage_history', ['cf_stage_history.left_at']));
        $f = $this->range($this->admin(), '2026-06-01', '2026-06-14');
        $this->assertSame(['missing' => ['cf_stage_history.left_at']], $this->svc->timeInStages($f));

        $this->svc->setTableColumns('cf_stage_history', null);
        $this->svc->setClientFilesColumns([
            'cf_files' => \Schema::getColumnListing('cf_files'),
            'cf_stages' => $this->columnsWithout('cf_stages', ['cf_stages.is_final']),
        ]);
        $this->assertSame(['missing' => ['cf_stages.is_final']], $this->svc->timeInStages($f));
    }

    public function test_client_files_not_installed()
    {
        $this->svc->setClientFilesAvailable(false);
        $admin = $this->admin();
        $this->assertNull($this->svc->timeInStages($this->range($admin, '2026-06-01', '2026-06-14')));
        \Auth::login($admin);
        $view = $this->ctl()->show($this->get(self::Q), 'stages');
        $this->assertSame(['unavailable' => true], $view->getData()['data']);
        $this->assertStringContainsString('Client Files module is not installed', $view->render());
        $this->assertSame(404, $this->status(function () {
            $this->ctl()->csv($this->get(self::Q), 'stages');
        }));
    }

    public function test_period_controls_and_no_conversation_tiles()
    {
        $this->fixture();
        \Auth::login($this->admin());
        $view = $this->ctl()->show($this->get(self::Q), 'stages');
        $this->assertNull($view->getData()['summary']);
        $this->assertArrayHasKey('7d', $view->getData()['presetRanges']);
        $html = $view->render();
        $this->assertStringContainsString('id="rp-preset-7d"', $html);
        $this->assertStringContainsString('June 1 to June 14, 2026', $html);
        $this->assertStringNotContainsString('id="rp-mailbox"', $html, 'client files have no mailbox');
        $this->assertStringNotContainsString('Conversations created', $html);
    }
}

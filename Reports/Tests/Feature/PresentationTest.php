<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Feature;

use Modules\Reports\Tests\TestCase;

/**
 * The page markup added in 0.2.0: summary tiles, nonce'd inline style and
 * script, escaping in the chart and the client files chips.
 */
class PresentationTest extends TestCase
{
    public function test_summary_tiles_match_the_reports()
    {
        $mb = $this->makeMailbox();
        $admin = $this->admin();
        $c = $this->conv($mb, '2026-06-10 09:00:00', ['closed_at' => '2026-06-11 09:00:00']);
        $this->reply($c, $admin, '2026-06-10 10:30:00');
        $this->conv($mb, '2026-06-12 09:00:00');
        \Auth::login($admin);

        foreach (['volume', 'response', 'workload', 'customers'] as $r) {
            $s = $this->ctl()->show($this->get(), $r)->getData()['summary'];
            $this->assertSame(['created' => 2, 'closed' => 1, 'median_first_reply' => 1.5, 'replied' => 1, 'awaiting' => 1], $s, $r);
        }
        $this->assertNull($this->ctl()->show($this->get(), 'clientfiles')->getData()['summary']);
    }

    public function test_preset_ranges_follow_the_filters()
    {
        \Auth::login($this->admin());
        $ranges = $this->ctl()->show($this->get(), 'volume')->getData()['presetRanges'];
        $this->assertSame(['from' => '2026-06-09', 'to' => '2026-06-15'], $ranges['7d']);
        $this->assertSame(['from' => '2026-05-17', 'to' => '2026-06-15'], $ranges['30d']);
        $this->assertSame(['from' => '2026-06-01', 'to' => '2026-06-15'], $ranges['month']);
        $this->assertArrayNotHasKey('custom', $ranges);
    }

    public function test_inline_style_and_scripts_carry_the_nonce()
    {
        $mb = $this->makeMailbox();
        $this->conv($mb, '2026-06-10 09:00:00');
        \Auth::login($this->admin());
        $html = $this->ctl()->index($this->get())->render();
        $nonce = \Helper::cspNonceAttr();
        $this->assertStringContainsString('<style ' . $nonce . '>' . "\n.rp {", $html);
        $this->assertStringContainsString('<script ' . $nonce . '>' . "\n(function () {\n    var toggle", $html);
        // No script or style tag of this module without a nonce.
        preg_match_all('/<(script|style)(\s[^>]*)?>\s*\n?\s*(\(function \(\) \{\n\s*var (toggle|form)|\.rp \{)/', $html, $m);
        $this->assertGreaterThanOrEqual(2, count($m[0]));
        foreach ($m[0] as $tag) {
            $this->assertStringContainsString('nonce=', $tag);
        }
    }

    public function test_chart_has_a_text_alternative_and_an_empty_state()
    {
        $mb = $this->makeMailbox();
        $this->conv($mb, '2026-06-10 09:00:00');
        \Auth::login($this->admin());
        $html = $this->ctl()->index($this->get())->render();
        $this->assertStringContainsString('aria-labelledby="rp-chart-title rp-chart-desc"', $html);
        $this->assertStringContainsString('data-label="Wednesday, June 10, 2026" data-created="1" data-closed="0"', $html);
        $this->assertStringContainsString('class="rp-table rp-day-table"', $html);

        $empty = $this->ctl()->show($this->get(['preset' => 'custom', 'from' => '2026-01-01', 'to' => '2026-01-31']), 'volume')->render();
        $this->assertStringContainsString('Nothing to chart', $empty);
        $this->assertStringNotContainsString('id="rp-chart"', $empty);
    }

    public function test_csv_buttons_say_what_they_download()
    {
        \Auth::login($this->admin());
        $this->assertStringContainsString('Download daily numbers (CSV)', $this->ctl()->show($this->get(), 'volume')->render());
        $this->assertStringContainsString('Download customer list (CSV)', $this->ctl()->show($this->get(), 'customers')->render());
    }
}

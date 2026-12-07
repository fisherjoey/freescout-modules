<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Tests\Unit;

use Modules\TicketNumber\Services\Formatter;
use Modules\TicketNumber\Tests\TestCase;

class FormatterTest extends TestCase
{
    private function d($s)
    {
        return new \DateTimeImmutable($s);
    }

    public function test_plain_number_with_prefix()
    {
        $this->assertSame('CC-42', Formatter::render('CC-{number}', 42, 1, $this->d('2026-06-15')));
    }

    public function test_padding_pads_but_never_truncates()
    {
        $this->assertSame('CC-00042', Formatter::render('CC-{number:5}', 42, 1, $this->d('2026-06-15')));
        $this->assertSame('CC-123456', Formatter::render('CC-{number:5}', 123456, 1, $this->d('2026-06-15')));
        $this->assertSame('T-7', Formatter::render('T-{number:1}', 7, 1, $this->d('2026-06-15')));
        $this->assertSame('T-0000000007', Formatter::render('T-{number:10}', 7, 1, $this->d('2026-06-15')));
    }

    public function test_date_tokens()
    {
        $d = $this->d('2026-03-09 10:00:00');
        $this->assertSame('2026-03-42', Formatter::render('{YYYY}-{MM}-{number}', 42, 1, $d));
        $this->assertSame('26/42', Formatter::render('{YY}/{number}', 42, 1, $d));
    }

    public function test_year_and_month_boundaries_follow_the_given_clock()
    {
        $this->assertSame('2026-12-9', Formatter::render('{YYYY}-{MM}-{number}', 9, 1, $this->d('2026-12-31 23:59:59')));
        $this->assertSame('2027-01-10', Formatter::render('{YYYY}-{MM}-{number}', 10, 1, $this->d('2027-01-01 00:00:00')));
        $this->assertSame('99-1', Formatter::render('{YY}-{number}', 1, 1, $this->d('2099-02-28')));
        $this->assertSame('00-1', Formatter::render('{YY}-{number}', 1, 1, $this->d('2100-02-28')));
    }

    public function test_mailbox_token_is_the_numeric_id()
    {
        $this->assertSame('M7-12', Formatter::render('M{mailbox}-{number}', 12, 7, $this->d('2026-01-01')));
    }

    public function test_unknown_or_misused_tokens_are_rejected()
    {
        foreach (['CC-{DD}{number}', 'CC-{number:0}', 'CC-{number:11}', 'CC-{YYYY:2}{number}', 'CC-{Number}', 'CC-{mailbox:3}{number}', 'CC-{nUmBeR}'] as $bad) {
            $this->assertFalse(Formatter::isValid($bad), $bad);
        }
    }

    public function test_only_whitelisted_literal_characters_are_allowed()
    {
        $bad = ['<b>{number}', 'CC {number}', 'CC[{number}]', '{{number}}', 'CC-{number}%s', '{{ $x }}-{number}', 'CC#{number}', "CC-{number}\n", 'É-{number}', 'CC-{number}"', "CC'{number}", '@php-{number}'];
        foreach ($bad as $format) {
            $this->assertFalse(Formatter::isValid($format), json_encode($format));
        }
        foreach (['CC-{number}', 'a.b_c/d-{number:3}', '{YYYY}/{number}', 'X{number}'] as $good) {
            $this->assertTrue(Formatter::isValid($good), $good);
        }
    }

    public function test_number_token_is_required_exactly_once()
    {
        $this->assertFalse(Formatter::isValid('CC-'));
        $this->assertFalse(Formatter::isValid('CC-{YYYY}'));
        $this->assertFalse(Formatter::isValid('CC-{number}-{number:3}'));
    }

    public function test_all_digit_formats_are_rejected()
    {
        $this->assertFalse(Formatter::isValid('{number}'));
        $this->assertFalse(Formatter::isValid('{YYYY}{number:5}'));
        $this->assertFalse(Formatter::isValid('{mailbox}{number}'));
    }

    public function test_length_limit()
    {
        $ok = str_repeat('A', Formatter::MAX_FORMAT_LENGTH - 8) . '{number}';
        $this->assertSame(Formatter::MAX_FORMAT_LENGTH, strlen($ok));
        $this->assertTrue(Formatter::isValid($ok));
        $this->assertFalse(Formatter::isValid('A' . $ok));
        $this->assertFalse(Formatter::isValid(''));
        $this->assertFalse(Formatter::isValid(null));
    }

    public function test_render_refuses_invalid_input()
    {
        foreach ([[ 'CC-{system}', 1 ], [ 'CC-{number}', 0 ], [ 'CC-{number}', -5 ], [ 'CC-{number}', '3' ]] as [$format, $n]) {
            try {
                Formatter::render($format, $n, 1, $this->d('2026-01-01'));
                $this->fail('Expected rejection of ' . $format . ' / ' . var_export($n, true));
            } catch (\InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_rendered_references_only_contain_safe_characters()
    {
        $out = Formatter::render('A._/-{YYYY}{MM}{YY}{mailbox}{number:10}', 4294967295, 4294967295, $this->d('2026-12-31'));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9._\/-]+$/', $out);
        $this->assertLessThanOrEqual(Formatter::MAX_REFERENCE_LENGTH, strlen($out));
    }
}

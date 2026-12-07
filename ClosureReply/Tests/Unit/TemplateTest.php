<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests\Unit;

use Modules\ClosureReply\Services\Template;
use PHPUnit\Framework\TestCase;

class TemplateTest extends TestCase
{
    private function values(array $over = [])
    {
        return array_merge([
            'reopen_date' => 'Wednesday, January 6, 2027 at 10:00 AM',
            'closure_label' => 'Winter break',
            'customer_first_name' => 'Pat',
            'mailbox_name' => 'Front Desk',
        ], $over);
    }

    public function test_only_the_four_variables_are_allowed()
    {
        $this->assertSame([], Template::unknownVariables('{reopen_date} {closure_label} {customer_first_name} {mailbox_name}'));
        $this->assertSame(['foo', 'REOPEN_DATE', '%subject%', ''], Template::unknownVariables('{foo} {REOPEN_DATE} {%subject%} {} {foo}'));
        // A lone brace is plain text.
        $this->assertSame([], Template::unknownVariables('Smile :-{'));
        $this->assertSame([], Template::unknownVariables('Wink ;-}'));
    }

    public function test_subject_substitutes_and_stays_one_line()
    {
        $s = Template::renderSubject('Closed for {closure_label} until {reopen_date}', $this->values(['closure_label' => "Line\r\nBcc: x@example.test"]));
        $this->assertSame('Closed for Line Bcc: x@example.test until Wednesday, January 6, 2027 at 10:00 AM', $s);
        $this->assertStringNotContainsString("\n", $s);
    }

    public function test_values_are_not_substituted_twice_or_by_core()
    {
        // A label that looks like a variable stays literal; core's {%var%}
        // syntax in a value is broken up so core's replacement cannot use it.
        $v = $this->values(['closure_label' => '{reopen_date}', 'customer_first_name' => '{%mailbox.email%}']);
        $this->assertSame('{reopen_date} { %mailbox.email%}', Template::renderSubject('{closure_label} {customer_first_name}', $v));
        $body = Template::renderBody('<p>{closure_label} {customer_first_name}</p>', $v);
        $this->assertStringContainsString('{reopen_date}', $body);
        $this->assertStringNotContainsString('{%mailbox.email%}', $body);
    }

    public function test_body_values_are_html_escaped()
    {
        $body = Template::renderBody('<p>Hi {customer_first_name}</p>', $this->values(['customer_first_name' => '<img src=x onerror=alert(1)>Eve']));
        $this->assertStringNotContainsString('<img', $body);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;Eve', $body);
    }

    public function test_body_is_sanitised_with_cores_purifier()
    {
        $dirty = '<p onclick="steal()">Hello <a href="https://example.test/x">link</a></p>'
            . '<script>alert(1)</script><style>p{}</style><iframe src="https://evil.test"></iframe>'
            . '<a href="javascript:alert(1)">bad</a><form><input name="bcc[]"></form>';
        $clean = Template::sanitizeBody($dirty);
        foreach (['<script', 'onclick', '<style', '<iframe', 'javascript:', '<form', '<input'] as $bad) {
            $this->assertStringNotContainsString($bad, $clean, $bad);
        }
        $this->assertStringContainsString('<a href="https://example.test/x">link</a>', $clean);
        $this->assertStringContainsString('<p>Hello', $clean);
    }

    public function test_render_body_sanitises_again()
    {
        // A template that was put in the database by hand is still cleaned.
        $body = Template::renderBody('<p>{mailbox_name}</p><script>alert(1)</script>', $this->values());
        $this->assertSame('<p>Front Desk</p>', $body);
    }
}

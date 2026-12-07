<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests\Unit;

use Modules\ClosureReply\Services\Guard;
use PHPUnit\Framework\TestCase;

class GuardTest extends TestCase
{
    private function h($extra)
    {
        return "From: pat@example.test\r\nTo: desk@example.test\r\nSubject: Hi\r\n" . $extra;
    }

    public function test_ordinary_mail_passes()
    {
        $this->assertNull(Guard::headerReason($this->h('')));
        // RFC 3834 says "no" is a person, but core skips its auto-reply for
        // any Auto-Submitted header, and the module is never less careful.
        $this->assertSame('core', Guard::headerReason($this->h("Auto-Submitted: no\r\n")));
        $this->assertNull(Guard::headerReason($this->h("Precedence: first-class\r\n")));
    }

    public function test_auto_submitted_in_any_form_is_suppressed()
    {
        foreach (['auto-replied', 'auto-generated', 'Auto-Notified', 'auto-replied (vacation)'] as $v) {
            $this->assertSame('auto-submitted', Guard::headerReason($this->h("Auto-Submitted: $v\r\n")), $v);
        }
        $this->assertSame('auto-submitted', Guard::headerReason($this->h("auto-submitted:auto-generated\r\n")));
    }

    public function test_x_auto_response_suppress_is_honoured()
    {
        $this->assertSame('x-auto-response-suppress', Guard::headerReason($this->h("X-Auto-Response-Suppress: All\r\n")));
        $this->assertSame('x-auto-response-suppress', Guard::headerReason($this->h("X-Auto-Response-Suppress: OOF, AutoReply\r\n")));
    }

    public function test_precedence_bulk_junk_list_in_any_case()
    {
        $this->assertSame('precedence', Guard::headerReason($this->h("Precedence: bulk\r\n")));
        $this->assertSame('precedence', Guard::headerReason($this->h("Precedence: Junk\r\n")));
        $this->assertSame('precedence', Guard::headerReason($this->h("Precedence: LIST\r\n")));
        $this->assertSame('x-precedence', Guard::headerReason($this->h("X-Precedence: bulk\r\n")));
    }

    public function test_lists_vacation_headers_and_null_return_path()
    {
        $this->assertSame('list-id', Guard::headerReason($this->h("List-Id: <news.example.test>\r\n")));
        $this->assertSame('list-unsubscribe', Guard::headerReason($this->h("List-Unsubscribe: <mailto:u@example.test>\r\n")));
        $this->assertSame('x-autoreply', Guard::headerReason($this->h("X-Autoreply: yes\r\n")));
        $this->assertSame('return-path', Guard::headerReason("Return-Path: <>\r\n" . $this->h('')));
    }

    public function test_folded_headers_and_the_body_are_handled()
    {
        // A folded value is joined to its header.
        $this->assertSame('auto-submitted', Guard::headerReason($this->h("Auto-Submitted:\r\n auto-replied\r\n")));
        // Text after the blank line is body, not a header.
        $this->assertNull(Guard::headerReason($this->h("\r\nAuto-Submitted: auto-replied\r\n")));
        $parsed = Guard::parseHeaders("Subject: one\r\n\ttwo\r\nX-A: 1\r\nX-A: 2\r\n");
        $this->assertSame(['one two'], $parsed['subject']);
        $this->assertSame(['1', '2'], $parsed['x-a']);
    }

    public function test_no_reply_style_addresses()
    {
        foreach (['noreply@example.test', 'no-reply@example.test', 'No_Reply@example.test', 'donotreply@example.test',
            'do-not-reply@example.test', 'MAILER-DAEMON@example.test', 'mailer_daemon@example.test', 'postmaster@example.test',
            'noreply+abc@example.test', 'no-reply-1234@example.test', 'bounce-77@example.test', 'bounces@example.test'] as $a) {
            $this->assertTrue(Guard::isNoReplyAddress($a), $a);
        }
        foreach (['pat@example.test', 'reply@example.test', 'nora@example.test', 'postmasters-guild@example.test',
            'bouncer@example.test', 'noreplyx@example.test'] as $a) {
            $this->assertFalse(Guard::isNoReplyAddress($a), $a);
        }
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests\Unit;

use Modules\ClosureReply\Services\ClosedNotices;
use PHPUnit\Framework\TestCase;

class SafeFirstNameTest extends TestCase
{
    /** @dataProvider good */
    public function test_plain_single_words_are_kept($name)
    {
        $this->assertSame($name, ClosedNotices::safeFirstName($name));
    }

    public function good()
    {
        return [['Maria'], ['Jean-Luc'], ["O'Brien"], ["O\u{2019}Brien"], ["Zo\u{00eb}"], ['Li'], [str_repeat('a', 30)]];
    }

    /** @dataProvider bad */
    public function test_everything_else_becomes_there($name)
    {
        $this->assertSame('there', ClosedNotices::safeFirstName($name));
    }

    public function bad()
    {
        return [
            [''], ['   '], [null], ['pat.lee'], ['pat lee'], ['your CRA refund is waiting https://x.example/c'],
            ['http://evil.example'], ['a@b.example'], ['<b>x</b>'], ['x1'], ["Pat\r\nBcc: a@b.example"], [str_repeat('a', 31)], ['-Jean'],
        ];
    }
}

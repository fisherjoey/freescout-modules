<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Tests\Unit;

use Modules\Audit\Services\Csv;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    /** @dataProvider formulaCells */
    public function test_formula_cells_get_a_leading_quote($in, $out)
    {
        $this->assertSame($out, Csv::cell($in));
    }

    public function formulaCells()
    {
        return [
            'equals' => ['=SUM(A1)', "'=SUM(A1)"],
            'plus' => ['+1', "'+1"],
            'minus' => ['-2+3', "'-2+3"],
            'at' => ['@cmd', "'@cmd"],
            'tab' => ["\t=1", "'\t=1"],
            'leading spaces' => ['  =1', "'  =1"],
            'hyperlink with quotes' => ['=HYPERLINK("http://x")', "\"'=HYPERLINK(\"\"http://x\"\")\""],
        ];
    }

    public function test_plain_text_is_unchanged()
    {
        $this->assertSame('Tax return 2019', Csv::cell('Tax return 2019'));
        $this->assertSame('a=b', Csv::cell('a=b'));
    }

    public function test_quotes_commas_and_newlines_are_quoted_per_rfc_4180()
    {
        $this->assertSame('"a,b"', Csv::cell('a,b'));
        $this->assertSame('"say ""hi"""', Csv::cell('say "hi"'));
        $this->assertSame("\"line1\r\nline2\"", Csv::cell("line1\r\nline2"));
        $this->assertSame("\"x\ny\"", Csv::cell("x\ny"));
    }

    public function test_integers_and_nulls()
    {
        $this->assertSame('-5', Csv::cell(-5));
        $this->assertSame('42', Csv::cell(42));
        $this->assertSame('', Csv::cell(null));
    }

    public function test_rows_end_with_crlf_and_document_starts_with_bom()
    {
        $doc = Csv::build(['A', 'B'], [[1, '=x'], ['p', 'q']]);
        $this->assertSame(Csv::BOM . "A,B\r\n1,'=x\r\np,q\r\n", $doc);
    }
}

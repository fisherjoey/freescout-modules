<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Reports\Tests\Unit;

use Modules\Reports\Services\Csv;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    public function test_plain_values_are_left_alone()
    {
        $this->assertSame('hello,42,1.5,', rtrim(Csv::row(['hello', 42, 1.5, null]), "\r\n"));
    }

    public function test_commas_quotes_and_newlines_are_quoted()
    {
        $this->assertSame('"a,b"', Csv::cell('a,b'));
        $this->assertSame('"say ""hi"""', Csv::cell('say "hi"'));
        $this->assertSame("\"two\nlines\"", Csv::cell("two\nlines"));
        $this->assertSame("\"cr\rhere\"", Csv::cell("cr\rhere"));
        $this->assertSame('" padded "', Csv::cell(' padded '));
    }

    public function test_formula_cells_are_neutralised()
    {
        $this->assertSame("'=SUM(A1:A9)", Csv::cell('=SUM(A1:A9)'));
        $this->assertSame("'+15551234", Csv::cell('+15551234'));
        $this->assertSame("'-2+3", Csv::cell('-2+3'));
        $this->assertSame("'@cmd", Csv::cell('@cmd'));
        $this->assertSame("'\tx", Csv::cell("\tx"));
        // Leading spaces do not hide a formula.
        $this->assertSame("' =1+1", Csv::cell(' =1+1'));
    }

    public function test_formula_and_quote_escaping_combine()
    {
        $this->assertSame('"\'=HYPERLINK(""http://x"",""y"")"', Csv::cell('=HYPERLINK("http://x","y")'));
    }

    public function test_numbers_we_computed_are_not_prefixed()
    {
        $this->assertSame('-5', Csv::cell(-5));
        $this->assertSame('-0.25', Csv::cell(-0.25));
        $this->assertSame('1', Csv::cell(true));
        // The same text as a string is user data and is prefixed.
        $this->assertSame("'-5", Csv::cell('-5'));
    }

    public function test_document_has_bom_header_and_crlf_rows()
    {
        $doc = Csv::build(['A', 'B'], [[1, 'x'], [2, '=y']]);
        $this->assertSame("\xEF\xBB\xBFA,B\r\n1,x\r\n2,'=y\r\n", $doc);
    }
}

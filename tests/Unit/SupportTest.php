<?php

namespace Tests\Unit;

use App\Support\Csv;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SupportTest extends TestCase
{
    #[Test]
    public function csv_cells_that_look_like_formulas_are_neutralized(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::cell('=HYPERLINK("x")'));
        $this->assertSame("'+1", Csv::cell('+1'));
        $this->assertSame("'-1", Csv::cell('-1'));
        $this->assertSame("'@SUM(A1)", Csv::cell('@SUM(A1)'));
        $this->assertSame("'\tx", Csv::cell("\tx"));
        $this->assertSame('Normal text', Csv::cell('Normal text'));
        $this->assertSame('12', Csv::cell(12));
        $this->assertSame('', Csv::cell(null));
    }

    #[Test]
    public function csv_rows_are_quoted_with_the_delimiter_of_the_language(): void
    {
        $handle = fopen('php://memory', 'w+');
        Csv::write($handle, ['Vuokra; "pääkonttori"', '=1', 1250.5], Csv::delimiterFor('fi'));
        rewind($handle);

        $this->assertSame("\"Vuokra; \"\"pääkonttori\"\"\";'=1;1250.5\n", stream_get_contents($handle));
        $this->assertSame(',', Csv::delimiterFor('en'));
    }

    #[Test]
    public function a_protected_cell_reads_back_as_it_was(): void
    {
        foreach (['=1', '+358 40 123', '-', '@x', 'plain', "'quoted'", ''] as $text) {
            $this->assertSame($text, Csv::plain(Csv::cell($text)));
        }
    }
}

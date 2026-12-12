<?php

namespace Tests\Unit;

use App\Support\Csv;
use PHPUnit\Framework\TestCase;

/**
 * CSV lines for Excel: quoting, numbers, and no formulas from user text.
 */
class CsvTest extends TestCase
{
    public function test_plain_values_and_numbers(): void
    {
        $this->assertSame("SR-0167,1315.5,,7\r\n", Csv::line(['SR-0167', 1315.5, null, 7]));
    }

    public function test_commas_quotes_and_line_breaks_are_quoted(): void
    {
        $this->assertSame("\"Garcia, Inc.\",\"Wiper 22\"\"\",\"two\nlines\"\r\n", Csv::line(['Garcia, Inc.', 'Wiper 22"', "two\nlines"]));
    }

    public function test_text_that_looks_like_a_formula_stays_text(): void
    {
        $this->assertSame("'=1+1,'+63 917,'-5,'@SUM(A1),₱1.00\r\n", Csv::line(['=1+1', '+63 917', '-5', '@SUM(A1)', '₱1.00']));
        $this->assertSame("-5\r\n", Csv::line([-5]), 'a real number stays a number');
    }
}

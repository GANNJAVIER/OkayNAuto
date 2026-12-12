<?php

namespace Tests\Unit;

use App\Support\ChartSummary;
use Tests\TestCase;

/**
 * A chart's figures in words, for screen readers.
 */
class ChartSummaryTest extends TestCase
{
    public function test_bar_and_line_charts_give_the_total_highest_and_lowest(): void
    {
        $this->assertSame(
            '3 points from Dec 1 to Dec 3. Net sales: total ₱3,500.00; highest ₱2,000.00 on Dec 2; lowest ₱500.00 on Dec 3.'
            .' Gross profit: total ₱900.00; highest ₱500.00 on Dec 2; lowest ₱100.00 on Dec 3.',
            ChartSummary::describe('bar', ['Dec 1', 'Dec 2', 'Dec 3'], [
                ['label' => 'Net sales', 'data' => [1000, 2000, 500]],
                ['label' => 'Gross profit', 'data' => [300, 500, 100]],
            ], currency: true),
        );
    }

    public function test_doughnut_charts_give_each_share_and_the_total(): void
    {
        $this->assertSame(
            'Current ₱6,000.00 (60%); Overdue ₱4,000.00 (40%). Total ₱10,000.00.',
            ChartSummary::describe('doughnut', ['Current', 'Overdue'], [['data' => [6000, 4000]]], currency: true),
        );
    }

    public function test_plain_numbers_and_empty_charts(): void
    {
        $this->assertSame('Units: total 7; highest 7 on Mon; lowest 7 on Mon.', ChartSummary::describe('line', ['Mon'], [['label' => 'Units', 'data' => [7]]]));
        $this->assertSame('No figures to show.', ChartSummary::describe('bar', [], [['data' => []]]));
    }
}

<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportService;
use App\Support\Csv;
use App\Support\Period;
use App\Support\SampleData;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports: an overview, one page per category (routes/modules/reports.php
 * limits {category} to ReportService::CATEGORIES), and a CSV of any one table.
 * The dates come from ?period= (default: this month), billing's month from
 * ?month=, and the sales grouping from ?by=day|week|month.
 */
class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function index(): View
    {
        return view('reports.index', [
            'categories' => ReportService::CATEGORIES,
            'overview' => $this->reports->overview(),
            'month' => Period::preset('month'),
        ]);
    }

    public function show(Request $request, string $category): View
    {
        $period = Period::fromRequest($request, 'month');

        return view('reports.show', [
            'category' => $category,
            'info' => ReportService::CATEGORIES[$category],
            'categories' => ReportService::CATEGORIES,
            'period' => $period,
        ] + $this->reports->page($category, $period, $this->options($request)));
    }

    /**
     * One table of a category page as CSV (?report=<key>), with the page's dates.
     */
    public function export(Request $request, string $category): StreamedResponse
    {
        $period = Period::fromRequest($request, 'month');
        $page = $this->reports->page($category, $period, $this->options($request));
        $report = $page['reports'][(string) $request->query('report')] ?? abort(404, 'Report not found.');

        $dates = match (ReportService::CATEGORIES[$category]['period']) {
            'range' => '-'.$period->from.'-to-'.$period->to,
            'month' => '-'.$page['options']['month'],
            default => '-as-of-'.SampleData::TODAY,
        };

        return Csv::download("{$category}-{$report->key}{$dates}", $report->headings(), $report->csvRows(), dated: false);
    }

    /**
     * @return array{by: mixed, month: mixed}
     */
    private function options(Request $request): array
    {
        return ['by' => $request->query('by'), 'month' => $request->query('month')];
    }
}

<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\Report;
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

    public function index(Request $request): View
    {
        return view('reports.index', [
            'categories' => $this->categories($request),
            'overview' => $this->reports->overview(),
            'showReceivables' => $request->user()->can('billing_view'),
            'showProfit' => $request->user()->can('reports_profit'),
            'month' => Period::preset('month'),
        ]);
    }

    public function show(Request $request, string $category): View
    {
        $this->allowed($request, $category);
        $period = Period::fromRequest($request, 'month');

        return view('reports.show', [
            'category' => $category,
            'info' => ReportService::CATEGORIES[$category],
            'categories' => $this->categories($request),
            'period' => $period,
        ] + $this->forUser($request, $this->reports->page($category, $period, $this->options($request))));
    }

    /**
     * One table of a category page as CSV (?report=<key>), with the page's dates.
     */
    public function export(Request $request, string $category): StreamedResponse
    {
        $this->allowed($request, $category);
        $period = Period::fromRequest($request, 'month');
        $page = $this->forUser($request, $this->reports->page($category, $period, $this->options($request)));
        $report = $page['reports'][(string) $request->query('report')] ?? abort(404, 'Report not found.');

        $dates = match (ReportService::CATEGORIES[$category]['period']) {
            'range' => '-'.$period->from.'-to-'.$period->to,
            'month' => '-'.$page['options']['month'],
            default => '-as-of-'.SampleData::TODAY,
        };

        return Csv::download("{$category}-{$report->key}{$dates}", $report->headings(), $report->csvRows(), dated: false);
    }

    /**
     * The report pages this account may open: customer reports (ReportService::
     * CUSTOMER_CATEGORIES) only with billing_view.
     *
     * @return array<string, array<string, string>> */
    private function categories(Request $request): array
    {
        return $request->user()->can('billing_view')
            ? ReportService::CATEGORIES
            : array_diff_key(ReportService::CATEGORIES, array_flip(ReportService::CUSTOMER_CATEGORIES));
    }

    private function allowed(Request $request, string $category): void
    {
        abort_unless(array_key_exists($category, $this->categories($request)), 403);
    }

    /**
     * Cost and profit (stats, columns and chart lines marked owner) only with
     * reports_profit, so they are neither shown nor downloaded by other roles.
     *
     * @param  array<string, mixed>  $page  ReportService::page()
     * @return array<string, mixed>
     */
    private function forUser(Request $request, array $page): array
    {
        $profit = $request->user()->can('reports_profit');
        $keep = fn (array $item) => $profit || ! ($item['owner'] ?? false);

        $page['stats'] = array_values(array_filter($page['stats'], $keep));
        if ($page['chart']) {
            $page['chart']['datasets'] = array_map(
                fn (array $dataset) => array_diff_key($dataset, ['owner' => true]),
                array_values(array_filter($page['chart']['datasets'], $keep)),
            );
        }
        if (! $profit) {
            $page['reports'] = array_map(fn (Report $report) => $report->withoutOwnerColumns(), $page['reports']);
        }

        return $page;
    }

    /**
     * @return array{by: mixed, month: mixed}
     */
    private function options(Request $request): array
    {
        return ['by' => $request->query('by'), 'month' => $request->query('month')];
    }
}

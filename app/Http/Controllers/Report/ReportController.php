<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Services\Report\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function index(): View
    {
        return view('reports.index', ['categories' => $this->reports->categories()]);
    }

    public function show(string $category): View
    {
        return view('reports.show', [
            'key' => $category,
            'category' => $this->reports->category($category),
            'preview' => $this->reports->preview($category),
        ]);
    }

    /**
     * PDF / Excel export (to be implemented with a PDF and spreadsheet library).
     */
    public function export(string $category, string $format): RedirectResponse
    {
        return $this->pending('reports.show', [$category]);
    }
}

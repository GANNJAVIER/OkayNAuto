<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\DashboardService;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * The overview. ?period=today|week|month|custom (&from=&to=) picks the
     * range of the sales figures and chart; the default is today.
     */
    public function __invoke(Request $request, DashboardService $dashboard): View
    {
        return view('dashboard.index', $dashboard->overview(Period::fromRequest($request)));
    }
}

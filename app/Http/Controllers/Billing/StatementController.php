<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\StatementService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StatementController extends Controller
{
    public function __construct(private StatementService $statements) {}

    public function index(Request $request): View
    {
        $period = $this->period($request);

        return view('billing.statements.index', [
            'period' => $period,
            'statements' => $this->statements->list($period),
            'months' => $this->statements->months(),
        ]);
    }

    public function show(Request $request, int $customer): View
    {
        $period = $this->period($request);

        return view('billing.statements.show', [
            'period' => $period,
            'statement' => $this->statements->forCustomer($customer, $period),
            'months' => $this->statements->months(),
        ]);
    }

    /**
     * @return array{type: string, start: string, end: string, month: string, date: string, label: string}
     */
    private function period(Request $request): array
    {
        return $this->statements->period($request->query('type'), $request->query('month'), $request->query('date'));
    }
}

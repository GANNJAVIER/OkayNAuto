<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Support\Pages;
use App\Services\Billing\StatementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StatementController extends Controller
{
    public function __construct(private StatementService $statements) {}

    public function index(Request $request): View
    {
        $period = $this->period($request);

        return view('billing.statements.index', [
            'period' => $period,
            'statements' => $statements = $this->statements->list($period), // the totals row counts every statement
            'rows' => Pages::of($statements),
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
     * Correct an issued (month-end) statement. Owner only (BR-14): the
     * correction and its reason go in the audit trail, and a corrected copy
     * is printed for the customer. An as-of statement is not issued, so it is
     * never corrected: fix the payment or sale instead.
     */
    public function correct(Request $request, int $customer): RedirectResponse
    {
        $months = array_keys($this->statements->months());

        $data = $request->validate([
            'month' => ['required', Rule::in($months)],
            'correction' => ['required', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'month.in' => 'Choose a month whose statement has been issued.',
            'correction.required' => 'Describe what is wrong on the statement and what it should say.',
        ], ['reason' => 'reason for the correction']);

        $found = $this->statements->correct($customer, $data['month'], $data['correction'], $data['reason']);

        return redirect()->route('billing.statements.show', ['customer' => $customer, 'type' => StatementService::FINAL, 'month' => $data['month']])
            ->with('success', "Correction to {$found->name}'s {$this->statements->months()[$data['month']]} statement recorded.");
    }

    /**
     * @return array{type: string, start: string, end: string, month: string, date: string, label: string}
     */
    private function period(Request $request): array
    {
        return $this->statements->period($request->query('type'), $request->query('month'), $request->query('date'));
    }
}

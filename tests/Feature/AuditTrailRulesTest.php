<?php

namespace Tests\Feature;

use App\Services\Admin\AuditLogService;
use App\Services\Admin\UserService;
use App\Services\Billing\Ledger;
use App\Services\Billing\StatementService;
use App\Services\Inventory\StockCountService;
use App\Services\Inventory\StockMovementService;
use Tests\TestCase;

/**
 * The audit trail records what happened in the modules, so its Billing and
 * Inventory entries must match those modules' records (Sales is checked in
 * SalesRulesTest).
 */
class AuditTrailRulesTest extends TestCase
{
    private function audit(string $module)
    {
        return app(AuditLogService::class)->entries(['module' => $module]);
    }

    public function test_billing_payments_match_the_ledger(): void
    {
        $payments = app(Ledger::class)->payments()->keyBy('reference');
        $entries = $this->audit('Billing')->filter(fn ($e) => str_starts_with($e->reference, 'OR-'));

        $this->assertNotEmpty($entries);
        foreach ($entries as $entry) {
            $payment = $payments[$entry->reference] ?? null;
            $this->assertNotNull($payment, "Audit entry {$entry->id}: {$entry->reference} is not a Billing payment.");
            $this->assertSame($payment->date, substr($entry->at, 0, 10), "Audit entry {$entry->id}: date differs from Billing.");
            $this->assertSame($payment->received_by, $entry->user, "Audit entry {$entry->id}: recorded by someone else in Billing.");
            $this->assertStringContainsString('₱'.number_format($payment->amount, 2), $entry->description);
        }
    }

    public function test_billing_statements_match_billing(): void
    {
        $statements = app(StatementService::class);
        $november = $statements->period('final', '2026-11', null);
        $numbers = $statements->list($november)->map(fn ($s) => $statements->forCustomer($s->customer_id, $november)->number);

        $prepared = $this->audit('Billing')->firstWhere('reference', 'November 2026');
        $this->assertStringContainsString($numbers->count().' final statements', $prepared->description);

        $this->audit('Billing')
            ->filter(fn ($e) => str_starts_with($e->reference, 'SOA-'))
            ->each(fn ($e) => $this->assertContains($e->reference, $numbers, "Audit entry {$e->id}: {$e->reference} is not a statement."));
    }

    public function test_inventory_entries_match_inventory(): void
    {
        $movements = app(StockMovementService::class)->list();
        $counts = app(StockCountService::class)->list()->keyBy('reference');

        foreach ($this->audit('Inventory') as $entry) {
            if (str_starts_with($entry->reference, 'ADJ-')) {
                $movement = $movements->firstWhere('reference', $entry->reference);
                $this->assertNotNull($movement, "Audit entry {$entry->id}: {$entry->reference} is not a stock movement.");
                $this->assertSame($movement->product, $entry->description);
                $this->assertSame($movement->user, $entry->user);
                $this->assertSame(substr($movement->date, 0, 10), substr($entry->at, 0, 10));
            }
            if (str_starts_with($entry->reference, 'PC-')) {
                $count = $counts[$entry->reference] ?? null;
                $this->assertNotNull($count, "Audit entry {$entry->id}: {$entry->reference} is not a stock count.");
                $this->assertSame($count->counted_by, $entry->user);
                $this->assertSame($count->date, substr($entry->at, 0, 10));
            }
        }
    }

    public function test_everyone_named_in_inventory_has_a_user_account(): void
    {
        $names = app(UserService::class)->users()->pluck('name');

        app(StockMovementService::class)->list()->pluck('user')
            ->merge(app(StockCountService::class)->list()->pluck('counted_by'))
            ->unique()
            ->each(fn ($name) => $this->assertContains($name, $names, "$name is named in Inventory but has no user account."));
    }
}

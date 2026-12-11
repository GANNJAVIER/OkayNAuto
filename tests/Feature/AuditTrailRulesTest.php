<?php

namespace Tests\Feature;

use App\Services\Admin\AuditLogService;
use App\Services\Admin\UserService;
use App\Services\Billing\Ledger;
use App\Services\Billing\StatementService;
use App\Services\Inventory\StockCountService;
use App\Services\Inventory\StockMovementService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierReturnService;
use App\Services\Sales\SaleService;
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

    public function test_purchasing_entries_match_purchasing(): void
    {
        $purchasing = app(PurchaseService::class);
        $orders = $purchasing->orders()->keyBy('number');
        $deliveries = $purchasing->deliveries()->keyBy('number');
        $returns = app(SupplierReturnService::class)->list()->keyBy('number');
        $entries = $this->audit('Purchasing');

        $this->assertCount(5, $entries);
        foreach ($entries as $entry) {
            [$at, $by] = match (substr($entry->reference, 0, 3)) {
                'PO-' => (function () use ($orders, $entry) {
                    $order = $orders[$entry->reference];

                    return $entry->action === 'Cancelled purchase order'
                        ? [$order->cancellation->at, $order->cancellation->by]
                        : [$order->ordered_at, $order->ordered_by];
                })(),
                'DR-' => [$deliveries[$entry->reference]->date, $deliveries[$entry->reference]->received_by],
                'SRN' => [$returns[$entry->reference]->date, $returns[$entry->reference]->returned_by],
            };
            $this->assertSame($at, $entry->at, "Audit entry {$entry->id}: time differs from Purchasing.");
            $this->assertSame($by, $entry->user, "Audit entry {$entry->id}: recorded by someone else in Purchasing.");
        }

        $this->assertStringContainsString($deliveries['DR-0031']->accepted.' items accepted', $entries->firstWhere('reference', 'DR-0031')->description);
        $this->assertStringContainsString('₱'.number_format($orders['PO-0062']->ordered_value, 2), $entries->firstWhere('reference', 'PO-0062')->description);
    }

    public function test_everyone_named_in_inventory_has_a_user_account(): void
    {
        $names = app(UserService::class)->users()->pluck('name');

        app(StockMovementService::class)->list()->pluck('user')
            ->merge(app(StockCountService::class)->list()->pluck('counted_by'))
            ->unique()
            ->each(fn ($name) => $this->assertContains($name, $names, "$name is named in Inventory but has no user account."));
    }

    public function test_user_activity_matches_the_audit_trail_or_the_sale(): void
    {
        $users = app(UserService::class);
        $audit = app(AuditLogService::class)->entries();
        $sales = app(SaleService::class);

        foreach ($users->users() as $user) {
            foreach ($users->find($user->id)->activity as $row) {
                // Logged: the same person, reference and minute in the audit trail.
                $logged = $audit->contains(fn ($e) => $e->reference === $row->reference && $e->user === $user->name && substr($e->at, 0, 16) === $row->at);
                if ($logged) {
                    continue;
                }

                // Not logged (an ordinary sale, a cancellation request): it must match the sale itself.
                $sale = $sales->findByNumber($row->reference);
                $this->assertNotNull($sale, "{$user->name}'s activity {$row->reference} at {$row->at} is in neither the audit trail nor Sales.");
                if (str_starts_with($row->action, 'Cancellation request')) {
                    $this->assertSame([$sale->cancellation->requested_at, $sale->cancellation->requested_by], [$row->at, $user->name], "{$row->reference}: cancellation request");
                } else {
                    $this->assertSame([$sale->date, $sale->cashier], [$row->at, $user->name], "{$row->reference}: time or cashier");
                    $this->assertEquals($sale->total, $row->amount, "{$row->reference}: amount");
                }
            }
        }
    }
}

<?php

namespace Tests\Feature\Sales;

use App\Enums\PaymentType;
use App\Enums\SaleStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Admin\UserService;
use App\Services\Billing\Ledger;
use App\Services\Dashboard\DashboardService;
use App\Services\Sales\ReturnService;
use App\Services\Sales\SaleService;
use Tests\TestCase;

/**
 * Sales rules: totals, pending items, the link to Billing, returns.
 */
class SalesRulesTest extends TestCase
{
    private function sales(): SaleService
    {
        return app(SaleService::class);
    }

    public function test_every_credit_sale_is_a_billing_receipt(): void
    {
        $credit = $this->sales()->list(['type' => 'credit'])
            ->reject(fn ($s) => $s->status === SaleStatus::Cancelled)
            ->map(fn ($s) => [$s->number, $s->customer_id, substr($s->date, 0, 10), $s->total])
            ->sortBy(0)->values()->all();

        $receipts = app(Ledger::class)->receipts()
            ->map(fn ($r) => [$r->reference, $r->customer_id, $r->date, $r->amount])
            ->sortBy(0)->values()->all();

        $this->assertEquals($receipts, $credit);
    }

    public function test_audit_trail_and_user_activity_point_at_real_sales_and_returns(): void
    {
        $returns = app(ReturnService::class);
        $exists = fn (string $ref) => str_starts_with($ref, 'RT-')
            ? $returns->find((int) substr($ref, 3)) !== null
            : $this->sales()->findByNumber($ref) !== null;

        $audit = app(AuditLogService::class)->entries(['module' => 'Sales']);
        $this->assertNotEmpty($audit);
        foreach ($audit as $entry) {
            $this->assertTrue($exists($entry->reference), "Audit entry {$entry->id} points at {$entry->reference}, which Sales does not have.");
        }

        foreach (app(UserService::class)->users() as $user) {
            foreach (app(UserService::class)->find($user->id)->activity->where('module', 'Sales') as $row) {
                $this->assertTrue($exists($row->reference), "{$user->name}'s activity points at {$row->reference}, which Sales does not have.");
            }
        }
    }

    public function test_cashiers_could_sign_in_when_they_made_each_sale(): void
    {
        $users = app(UserService::class)->users()->keyBy('name');

        foreach ($this->sales()->list() as $sale) {
            $user = $users[$sale->cashier] ?? null;
            $this->assertNotNull($user, "{$sale->number}: {$sale->cashier} is not a user.");
            $this->assertGreaterThanOrEqual($user->created_at, $sale->date, "{$sale->number}: {$sale->cashier} did not have an account yet.");
            if ($user->deactivated_at) {
                $this->assertLessThan($user->deactivated_at, $sale->date, "{$sale->number}: {$sale->cashier} was deactivated.");
            }
            if ($user->locked_at) {
                $this->assertLessThan($user->locked_at, $sale->date, "{$sale->number}: {$sale->cashier} was locked out.");
            }
        }
    }

    public function test_sale_totals_use_the_stored_line_prices(): void
    {
        $sale = $this->sales()->find(121);

        // Brake pads were ₱1,250.00 on Nov 12; today they are ₱1,315.00.
        $this->assertEquals(1250.00, $sale->items->first()->unit_price);
        $this->assertEquals(10000.00, $sale->subtotal);
        $this->assertEquals(200.00, $sale->discount);
        $this->assertEquals(9800.00, $sale->total);
    }

    public function test_short_stock_becomes_pending_items(): void
    {
        $sale = $this->sales()->find(167);
        $wipers = $sale->items->firstWhere('sku', 'WPR-BLD-22');

        $this->assertSame(SaleStatus::PartiallyReleased, $sale->status);
        $this->assertSame(2, $wipers->pending);
        $this->assertSame(0, $wipers->releasable); // none in stock yet

        $brakes = $this->sales()->find(154)->items->first();
        $this->assertSame(2, $brakes->pending);
        $this->assertSame(2, $brakes->releasable); // stock has arrived
    }

    public function test_cash_sale_change(): void
    {
        $sale = $this->sales()->find(167);

        $this->assertSame(PaymentType::Cash, $sale->payment_type);
        $this->assertEquals(1315.00, $sale->total);
        $this->assertEquals(185.00, $sale->change);
    }

    public function test_todays_totals_leave_out_cancelled_sales_and_match_the_dashboard(): void
    {
        $summary = $this->sales()->summary();
        $dashboard = app(DashboardService::class)->overview();

        $this->assertEquals(6590.00, $summary['sales_today']);
        $this->assertSame(6, $summary['transactions_today']);
        $this->assertEquals(3460.00, $summary['credit_today']);
        // No refund today, so the dashboard's net sales are the day's receipts.
        $this->assertEquals($summary['sales_today'], $dashboard['stats']['net_sales']);
        $this->assertSame($summary['transactions_today'], $dashboard['stats']['sales_count']);
        $this->assertSame('SR-0167', $dashboard['recent_sales']->first()->reference);

        $this->assertSame(SaleStatus::Cancelled, $this->sales()->find(152)->status);
        $this->assertSame(SaleStatus::CancelRequested, $this->sales()->find(165)->status);
    }

    public function test_receipt_numbers(): void
    {
        $this->assertSame('SR-0168', $this->sales()->nextNumber());
        $this->assertSame(159, $this->sales()->findByNumber('sr-159')->id);
        $this->assertNull($this->sales()->findByNumber('nothing'));
    }

    public function test_returns_refund_the_stored_price_and_restock_only_sellable_items(): void
    {
        $returns = app(ReturnService::class);

        $damaged = $returns->find(11);   // cracked spark plug, refunded
        $this->assertEquals(520.00, $damaged->refund_total);
        $this->assertSame(0, $damaged->restocked);
        $this->assertSame(1, $damaged->set_aside);

        $sellable = $returns->find(12);  // unopened air filter, refunded at the Dec 3 price
        $this->assertEquals(360.00, $sellable->refund_total);
        $this->assertSame(1, $sellable->restocked);

        $exchange = $returns->find(13);  // leaking bottle swapped for a new one
        $this->assertEquals(0.0, $exchange->refund_total);
        $this->assertSame(1, $exchange->exchanged);
    }

    public function test_only_released_items_not_yet_returned_can_be_returned(): void
    {
        $returns = app(ReturnService::class);

        $lines = $returns->returnableLines($this->sales()->find(159));
        $this->assertSame(3, $lines->first()->returnable); // 4 bought, 1 exchanged

        $wipers = $returns->returnableLines($this->sales()->find(167))->firstWhere('sku', 'WPR-BLD-22');
        $this->assertSame(0, $wipers->returnable); // still pending

        $this->assertTrue($returns->withinPeriod($this->sales()->find(159)));
        $this->assertFalse($returns->withinPeriod($this->sales()->find(130)));
    }

    public function test_billing_receipts_are_read_from_sales(): void
    {
        // Billing keeps no receipt list of its own.
        $this->assertStringNotContainsString("'reference' => 'SR-", file_get_contents(app_path('Services/Billing/Ledger.php')));

        $receipt = app(Ledger::class)->receipts()->firstWhere('reference', 'SR-0163');
        $this->assertSame('Coolant Green (4L) ×1', $receipt->description);
        $this->assertEquals(760, $receipt->amount); // ₱765 less the ₱5 discount
    }
}

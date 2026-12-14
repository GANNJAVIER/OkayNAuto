<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stored functions that search, filter and total the sales inside PostgreSQL,
 * so a screen gets one page or one row of totals instead of every sale
 * (1,000,000 with the generated history). Plus the indexes they use.
 *
 *   sales_matching(...)        the Sales History filters (inlined into the two below)
 *   search_sales(...)          one page of matching sale ids, newest first
 *   search_sales_totals(...)   how many match, and the totals row of every page
 *   sales_figures(from, to, by)        gross, discounts, cost per day, week or month (dashboard, reports)
 *   sales_by_product(from, to)         quantity, sales and cost per product
 *   sales_by_payment_type(from, to)    cash and credit: number of sales and amount
 *   pending_and_cancellations()        the Sales History's waiting work
 *   credit_receipts(cutoff)            Billing's receipts: credit sales with what is owed on each
 *
 * Totals read the sale's own item_count, subtotal and cost (kept by the
 * trigger sale_items_totals, migration add_sale_totals), not its lines.
 * They are SECURITY INVOKER (the caller's privileges apply) and only the
 * website's roles may execute them. A cancelled sale (cancellation approved)
 * never counts.
 */
return new class extends Migration
{
    public const FUNCTIONS = [
        'sales_matching(text, text, text, date, date)',
        'search_sales(text, text, text, date, date, integer, integer)',
        'search_sales_totals(text, text, text, date, date)',
        'sales_figures(date, date, text)',
        'sales_by_product(date, date)',
        'sales_by_payment_type(date, date)',
        'pending_and_cancellations()',
        'credit_receipts(date)',
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            -- The Sales History filters. LANGUAGE sql and STABLE, so PostgreSQL
            -- inlines it into the caller and still uses the indexes and LIMIT.
            -- p_status: completed, partially_released, cancel_requested, cancelled.
            CREATE OR REPLACE FUNCTION sales_matching(p_q text, p_type text, p_status text, p_from date, p_to date)
            RETURNS SETOF sales LANGUAGE sql STABLE AS $$
                SELECT s.* FROM sales s
                WHERE (p_type IS NULL OR s.payment_type = p_type)
                  AND (p_from IS NULL OR s.sold_at >= p_from)
                  AND (p_to IS NULL OR s.sold_at < p_to + 1)
                  AND (p_status IS NULL OR CASE p_status
                        WHEN 'cancelled' THEN s.cancel_approved IS TRUE
                        WHEN 'cancel_requested' THEN s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL
                        WHEN 'partially_released' THEN s.cancel_approved IS NOT TRUE
                            AND NOT (s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL)
                            AND EXISTS (SELECT 1 FROM sale_items i WHERE i.sale_id = s.id AND i.released < i.quantity)
                        WHEN 'completed' THEN s.cancel_approved IS NOT TRUE
                            AND NOT (s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL)
                            AND NOT EXISTS (SELECT 1 FROM sale_items i WHERE i.sale_id = s.id AND i.released < i.quantity)
                        ELSE false END)
                  AND (p_q IS NULL
                        OR s.id = CASE WHEN p_q ~ '^\s*(sr-?)?0*[0-9]{1,9}\s*$' THEN substring(p_q FROM '[1-9][0-9]*')::bigint END
                        OR lower(sale_number(s.id)) LIKE '%' || lower(p_q) || '%'
                        OR (s.customer_id IS NULL AND 'walk-in' LIKE '%' || lower(p_q) || '%')
                        OR s.customer_id IN (SELECT c.id FROM customers c WHERE lower(c.name) LIKE '%' || lower(p_q) || '%')
                        OR EXISTS (SELECT 1 FROM sale_items i JOIN products p ON p.id = i.product_id
                                   WHERE i.sale_id = s.id AND lower(p.name) LIKE '%' || lower(p_q) || '%'))
            $$;

            CREATE OR REPLACE FUNCTION search_sales(p_q text, p_type text, p_status text, p_from date, p_to date,
                                                    p_limit integer DEFAULT 25, p_offset integer DEFAULT 0)
            RETURNS TABLE (id bigint) LANGUAGE sql STABLE AS $$
                SELECT m.id FROM sales_matching(p_q, p_type, p_status, p_from, p_to) m
                ORDER BY m.sold_at DESC, m.id DESC
                LIMIT p_limit OFFSET p_offset
            $$;

            -- matches: every matching sale; counted/items/total: those not cancelled (the totals row).
            CREATE OR REPLACE FUNCTION search_sales_totals(p_q text, p_type text, p_status text, p_from date, p_to date)
            RETURNS TABLE (matches bigint, counted bigint, items bigint, total numeric) LANGUAGE sql STABLE AS $$
                SELECT count(*),
                       count(*) FILTER (WHERE m.cancel_approved IS NOT TRUE),
                       coalesce(sum(m.item_count) FILTER (WHERE m.cancel_approved IS NOT TRUE), 0),
                       coalesce(sum(m.subtotal - m.discount) FILTER (WHERE m.cancel_approved IS NOT TRUE), 0)
                FROM sales_matching(p_q, p_type, p_status, p_from, p_to) m
            $$;

            -- Counted sales (not cancelled) from p_from to p_to, in one row (p_by NULL)
            -- or one row per day, week (from Monday) or month: part = its first day.
            CREATE OR REPLACE FUNCTION sales_figures(p_from date, p_to date, p_by text DEFAULT NULL)
            RETURNS TABLE (part date, sales bigint, gross numeric, discounts numeric, cost numeric)
            LANGUAGE sql STABLE AS $$
                SELECT CASE WHEN p_by IS NULL THEN p_from ELSE date_trunc(p_by, s.sold_at)::date END,
                       count(*), coalesce(sum(s.subtotal), 0), coalesce(sum(s.discount), 0), coalesce(sum(s.cost), 0)
                FROM sales s
                WHERE s.sold_at >= p_from AND s.sold_at < p_to + 1 AND s.cancel_approved IS NOT TRUE
                GROUP BY 1 ORDER BY 1
            $$;

            CREATE OR REPLACE FUNCTION sales_by_product(p_from date, p_to date)
            RETURNS TABLE (product_id bigint, quantity bigint, sales numeric, cost numeric)
            LANGUAGE sql STABLE AS $$
                SELECT i.product_id, sum(i.quantity), sum(i.quantity * i.unit_price), sum(i.quantity * i.unit_cost)
                FROM sales s JOIN sale_items i ON i.sale_id = s.id
                WHERE s.sold_at >= p_from AND s.sold_at < p_to + 1 AND s.cancel_approved IS NOT TRUE
                GROUP BY i.product_id
            $$;

            -- Amount after discounts, before refunds.
            CREATE OR REPLACE FUNCTION sales_by_payment_type(p_from date, p_to date)
            RETURNS TABLE (payment_type text, sales bigint, amount numeric)
            LANGUAGE sql STABLE AS $$
                SELECT s.payment_type::text, count(*), coalesce(sum(s.subtotal - s.discount), 0)
                FROM sales s
                WHERE s.sold_at >= p_from AND s.sold_at < p_to + 1 AND s.cancel_approved IS NOT TRUE
                GROUP BY s.payment_type
            $$;

            -- Sales waiting for stock (not cancelled or waiting on a cancellation), the
            -- items they wait for, and cancellations waiting for the owner.
            CREATE OR REPLACE FUNCTION pending_and_cancellations()
            RETURNS TABLE (pending_sales bigint, pending_items bigint, cancel_requests bigint)
            LANGUAGE sql STABLE AS $$
                -- The sale is checked per pending line (a subquery on its primary key): the
                -- planner cannot estimate released < quantity and would scan every sale.
                SELECT count(DISTINCT p.sale_id), coalesce(sum(p.quantity - p.released), 0),
                       (SELECT count(*) FROM sales s WHERE s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL)
                FROM sale_items p
                WHERE p.released < p.quantity
                  AND (SELECT s.cancel_approved IS NOT TRUE AND NOT (s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL)
                       FROM sales s WHERE s.id = p.sale_id)
            $$;

            -- Billing's receipts up to p_cutoff (all when NULL): credit sales not cancelled, owing
            -- their lines less the discount, less items refunded on returns made by the cutoff.
            CREATE OR REPLACE FUNCTION credit_receipts(p_cutoff date DEFAULT NULL)
            RETURNS TABLE (id bigint, customer_id bigint, sold_on date, amount numeric, description text)
            LANGUAGE sql STABLE AS $$
                SELECT s.id, s.customer_id, s.sold_at::date,
                       round(s.subtotal - s.discount - coalesce(r.refunded, 0), 2), t.description
                FROM sales s
                CROSS JOIN LATERAL (
                    SELECT string_agg(p.name || ' ×' || i.quantity, ', ' ORDER BY i.id) AS description
                    FROM sale_items i JOIN products p ON p.id = i.product_id WHERE i.sale_id = s.id) t
                LEFT JOIN LATERAL (
                    SELECT sum(ri.quantity * si.unit_price) AS refunded
                    FROM sale_returns sr
                    JOIN sale_return_items ri ON ri.sale_return_id = sr.id AND ri.resolution = 'refund'
                    JOIN sale_items si ON si.sale_id = sr.sale_id AND si.product_id = ri.product_id
                    WHERE sr.sale_id = s.id AND (p_cutoff IS NULL OR sr.returned_at < p_cutoff + 1)) r ON true
                WHERE s.payment_type = 'credit' AND s.cancel_approved IS NOT TRUE
                  AND (p_cutoff IS NULL OR s.sold_at < p_cutoff + 1)
                ORDER BY s.sold_at, s.id
            $$;
            SQL);

        foreach (self::FUNCTIONS as $function) {
            DB::statement("REVOKE EXECUTE ON FUNCTION $function FROM PUBLIC");
            DB::statement("GRANT EXECUTE ON FUNCTION $function TO okn_app, okn_readonly");
        }

        // Indexes for the queries above (the 1,000,000-sale history).
        DB::unprepared(<<<'SQL'
            -- Newest first, for the Sales History page (ORDER BY sold_at DESC, id DESC LIMIT 25).
            CREATE INDEX IF NOT EXISTS sales_sold_at_id_index ON sales (sold_at DESC, id DESC);
            -- Billing reads only the credit sales: a small part of the table.
            CREATE INDEX IF NOT EXISTS sales_credit_index ON sales (sold_at, id) WHERE payment_type = 'credit';
            -- Waiting work: cancellations waiting for the owner, items waiting for stock.
            CREATE INDEX IF NOT EXISTS sales_cancel_waiting_index ON sales (id)
                WHERE cancel_requested_at IS NOT NULL AND cancel_decided_at IS NULL;
            CREATE INDEX IF NOT EXISTS sale_items_pending_index ON sale_items (sale_id) INCLUDE (quantity, released) WHERE released < quantity;
            -- Totals read the lines straight from the index (index-only scan).
            CREATE INDEX IF NOT EXISTS sale_items_totals_index ON sale_items (sale_id) INCLUDE (quantity, unit_price, unit_cost, product_id);
            CREATE INDEX IF NOT EXISTS customer_payments_customer_index ON customer_payments (customer_id, paid_on);
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS sales_sold_at_id_index, sales_credit_index, sales_cancel_waiting_index,
                sale_items_pending_index, sale_items_totals_index, customer_payments_customer_index;
            SQL);
        foreach (array_reverse(self::FUNCTIONS) as $function) {
            DB::statement("DROP FUNCTION IF EXISTS $function");
        }
    }
};

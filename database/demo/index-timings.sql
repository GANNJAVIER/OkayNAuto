-- Index timings for the presentation: each query with its index, then without it.
-- Run as the owner of the tables (okaynauto), with the 1,000,000-sale history loaded:
--   psql -h ::1 -U okaynauto -d okaynauto -f database/demo/index-timings.sql
-- "Without" drops the index inside a transaction and rolls it back, so nothing
-- changes (the table is locked for those seconds: not while the shop is open).
\timing on
\pset pager off

\echo '=== 1. Sales History, newest page (search_sales) ==='
\echo '--- with sales_sold_at_id_index'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT * FROM search_sales(NULL, NULL, NULL, NULL, NULL, 15, 0);
BEGIN;
DROP INDEX sales_sold_at_id_index;
DROP INDEX sales_sold_at_index;
\echo '--- without'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT * FROM search_sales(NULL, NULL, NULL, NULL, NULL, 15, 0);
ROLLBACK;

\echo '=== 2. Billing: the credit sales this year (1.6% of all sales) ==='
\echo '--- with sales_credit_index'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT count(*), sum(subtotal - discount) FROM sales WHERE payment_type = 'credit' AND sold_at >= '2026-01-01';
BEGIN;
DROP INDEX sales_credit_index;
\echo '--- without'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT count(*), sum(subtotal - discount) FROM sales WHERE payment_type = 'credit' AND sold_at >= '2026-01-01';
ROLLBACK;

\echo '=== 3. One customer''s credit sales this year ==='
\echo '--- with sales_customer_id_sold_at_index'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT count(*), sum(subtotal) FROM sales WHERE customer_id = 1 AND sold_at >= '2026-01-01';
BEGIN;
DROP INDEX sales_customer_id_sold_at_index;
\echo '--- without'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT count(*), sum(subtotal) FROM sales WHERE customer_id = 1 AND sold_at >= '2026-01-01';
ROLLBACK;

\echo '=== 4. Items waiting for stock (pending_and_cancellations) ==='
\echo '--- with sale_items_pending_index and sales_cancel_waiting_index'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT * FROM pending_and_cancellations();
BEGIN;
DROP INDEX sale_items_pending_index;
DROP INDEX sales_cancel_waiting_index;
\echo '--- without'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT * FROM pending_and_cancellations();
ROLLBACK;

\echo '=== 5. One receipt with its lines (opening a sale) ==='
\echo '--- with sale_items_totals_index'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT * FROM sale_items WHERE sale_id = 1500000;
BEGIN;
DROP INDEX sale_items_totals_index;
ALTER TABLE sale_items DROP CONSTRAINT sale_items_sale_id_product_id_unique;
\echo '--- without'
EXPLAIN (ANALYZE, COSTS OFF, SUMMARY ON) SELECT * FROM sale_items WHERE sale_id = 1500000;
ROLLBACK;

\echo '=== 6. Sales History totals row: stored totals (trigger) vs adding up 1.6 million lines ==='
\echo '--- with sales.item_count / subtotal (kept by sale_items_totals)'
SELECT count(*), sum(item_count), sum(subtotal - discount) FROM sales WHERE cancel_approved IS NOT TRUE;
\echo '--- adding up the lines'
SELECT count(*), sum(t.q), sum(t.p - s.discount) FROM sales s
JOIN (SELECT sale_id, sum(quantity) AS q, sum(quantity * unit_price) AS p FROM sale_items GROUP BY sale_id) t ON t.sale_id = s.id
WHERE s.cancel_approved IS NOT TRUE;

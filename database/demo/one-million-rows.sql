-- Rubric 1: 1,000,000 generated receipts, all with valid foreign keys.
-- They are made by generate_series() in the procedure generate_sales_history
-- (database/migrations/2026_12_15_000300_create_sales_history_generator.php,
--  run with: php artisan okaynauto:generate-history).
--
--   psql -h ::1 -U okaynauto -d okaynauto -f database/demo/one-million-rows.sql
\set ECHO queries
SET timezone = 'Asia/Manila';   -- as the website does (config/database.php)
\timing on

-- How many rows: the generated receipts are numbered from 1,000,001.
SELECT count(*) FILTER (WHERE id > 1000000) AS generated_sales,
       count(*)                             AS all_sales
FROM sales;
SELECT count(*) AS sale_lines FROM sale_items;

-- The heart of the generator: one row per number from generate_series().
SELECT pg_get_functiondef('generate_sales_history'::regproc) ~ 'generate_series' AS uses_generate_series;

-- Every foreign key holds: each count below must be 0.
SELECT count(*) AS lines_without_a_sale    FROM sale_items i LEFT JOIN sales s    ON s.id = i.sale_id     WHERE s.id IS NULL;
SELECT count(*) AS lines_without_a_product FROM sale_items i LEFT JOIN products p ON p.id = i.product_id  WHERE p.id IS NULL;
SELECT count(*) AS sales_without_a_cashier FROM sales s LEFT JOIN users u         ON u.id = s.cashier_id  WHERE u.id IS NULL;
SELECT count(*) AS credit_sales_without_a_customer
FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
WHERE s.customer_id IS NOT NULL AND c.id IS NULL;

-- PostgreSQL enforces them too: the constraints are there and validated.
SELECT conrelid::regclass AS table_name, conname, convalidated
FROM pg_constraint
WHERE contype = 'f' AND conrelid IN ('sales'::regclass, 'sale_items'::regclass)
ORDER BY 1, 2;

-- Spread over time, like real trading.
SELECT extract(year FROM sold_at)::int AS year, count(*) AS receipts, sum(subtotal - discount) AS net_sales
FROM sales WHERE id > 1000000 GROUP BY 1 ORDER BY 1;

SELECT pg_size_pretty(pg_database_size(current_database())) AS database_size;

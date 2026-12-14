-- Rubric 3: stored functions for searching, filtering, totals and reports.
-- The website calls the same functions (SaleService, SalesFigures, SaleRecords).
-- database/migrations/2026_12_15_000400_create_read_functions.php
--
--   psql -h ::1 -U okaynauto -d okaynauto -f database/demo/read-functions.sql
\set ECHO queries
SET timezone = 'Asia/Manila';   -- as the website does (config/database.php)
\timing on
SET ROLE okn_cashier;   -- run as the website does

-- Search and filter: Sales History, one page of 20 (search text, payment type, status, dates).
SELECT * FROM search_sales('oil', 'credit', NULL, '2026-01-01', '2026-12-31', 20, 0);
-- The page's count and totals row for the same filters.
SELECT * FROM search_sales_totals('oil', 'credit', NULL, '2026-01-01', '2026-12-31');

-- Reports: net sales by month for 2025, best sellers, sales by payment type.
SELECT * FROM sales_figures('2025-01-01', '2025-12-31', 'month');
SELECT * FROM sales_by_product('2025-01-01', '2025-12-31') LIMIT 10;
SELECT * FROM sales_by_payment_type('2025-01-01', '2025-12-31');

-- Waiting work for the dashboard, and Billing's credit receipts up to a date.
SELECT * FROM pending_and_cancellations() LIMIT 10;
SELECT count(*) AS credit_receipts FROM credit_receipts('2026-12-07');

-- A calculation used everywhere: the receipt number.
SELECT sale_number(1999999) AS receipt;

-- Who may call them: the website's roles and okn_readonly, never PUBLIC.
SELECT p.proname,
       has_function_privilege('okn_app', p.oid, 'EXECUTE')      AS website,
       has_function_privilege('okn_readonly', p.oid, 'EXECUTE') AS readonly,
       has_function_privilege('public', p.oid, 'EXECUTE')       AS everyone
FROM pg_proc p
WHERE p.oid IN ('search_sales'::regproc, 'search_sales_totals'::regproc, 'sales_figures'::regproc, 'sales_by_product'::regproc,
                'sales_by_payment_type'::regproc, 'pending_and_cancellations'::regproc, 'credit_receipts'::regproc, 'sale_number'::regproc);
RESET ROLE;

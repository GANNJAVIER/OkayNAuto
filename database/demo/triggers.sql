-- Rubric 6: triggers. 19 triggers on 13 tables; each block below is rolled back.
-- database/migrations/2026_12_15_000200_create_triggers.php, …000250_add_sale_totals.php
--
--   psql -h ::1 -U okaynauto -d okaynauto -f database/demo/triggers.sql
\set ON_ERROR_ROLLBACK on
\set ECHO queries
SET timezone = 'Asia/Manila';   -- as the website does (config/database.php)

SELECT c.relname AS table_name, t.tgname AS trigger_name, p.proname AS function_name
FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid JOIN pg_proc p ON p.oid = t.tgfoid
WHERE c.relnamespace = 'public'::regnamespace AND NOT t.tgisinternal ORDER BY 1, 2;

BEGIN;
-- 1. Stock: a stock movement updates the product's stock and refuses to go below zero.
SELECT id, name, stock FROM products WHERE id = 1;
INSERT INTO stock_movements (product_id, type, source, reference, quantity, user_id)
VALUES (1, 'stock_out', 'Demo', 'DEMO', -2, 1);
SELECT id, name, stock FROM products WHERE id = 1;     -- 2 less
INSERT INTO stock_movements (product_id, type, source, reference, quantity, user_id)
VALUES (1, 'stock_out', 'Demo', 'DEMO', -100000, 1);   -- refused: below zero

-- 2. History cannot be rewritten, even by the owner of the tables.
UPDATE stock_movements SET quantity = 0 WHERE id = (SELECT min(id) FROM stock_movements);
DELETE FROM audit_logs WHERE id = (SELECT min(id) FROM audit_logs);

-- 3. Business rules: no future dates, a voided payment stays as it was.
UPDATE customer_payments SET paid_on = current_date + 30 WHERE id = 30;
UPDATE sales SET sold_at = now() + interval '1 day' WHERE id = 167;

-- 4. A change made outside the website (here: psql as the owner) is written to the audit trail.
UPDATE customers SET phone = '0917 000 0000' WHERE id = (SELECT min(id) FROM customers);
SELECT at, module, event, action, description, changes FROM audit_logs ORDER BY id DESC LIMIT 1;

-- 5. A sale's totals follow its lines.
SELECT id, item_count, subtotal, cost FROM sales WHERE id = 167;
UPDATE sale_items SET quantity = quantity + 1 WHERE id = (SELECT min(id) FROM sale_items WHERE sale_id = 167);
SELECT id, item_count, subtotal, cost FROM sales WHERE id = 167;
ROLLBACK;

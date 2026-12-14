-- Every INSERT, UPDATE and DELETE the website makes goes through a stored procedure.
-- This script plays the website's cashier role, shows what is refused and why, and rolls everything back.
--
--   psql -h ::1 -U okaynauto -d okaynauto -f database/demo/write-procedures.sql
--
-- ON_ERROR_ROLLBACK keeps the demo going after each expected error (psql sets a savepoint per statement).
\set ON_ERROR_ROLLBACK on
\set ECHO queries
SET timezone = 'Asia/Manila';   -- as the website does (config/database.php)

BEGIN;
SET ROLE okn_cashier;   -- what the website does for a signed-in cashier (UseDatabaseRole)

-- 1. The website's roles cannot write to the tables directly.
INSERT INTO categories (name) VALUES ('Written directly');
UPDATE products SET cost = 1 WHERE id = 1;
DELETE FROM customers WHERE id = 1;

-- 2. It can write through a procedure: validated, then saved.
CALL category_add(p_actor => 2, p_name => 'Demo category');
SELECT id, name FROM categories WHERE name = 'Demo category';

-- 3. Validation: each refusal is SQLSTATE OKN01 with the form field in HINT (the website shows it under that field).
CALL category_add(p_actor => 2, p_name => '   ');                -- blank
CALL category_add(p_actor => 2, p_name => 'DEMO CATEGORY');      -- unique violation caught and answered in words
CALL stock_post(p_actor => 2, p_product_id => 1, p_type => 'stock_out', p_source => 'Demo', p_reference => 'DEMO',
                p_quantity => -100000);                          -- the stock trigger refuses going below zero
CALL sale_add(p_actor => 2, p_id => 999999999, p_payment_type => 'cash', p_customer_id => NULL,
              p_lines => '[{"product_id": 1, "quantity": 1, "unit_price": 300, "unit_cost": 240, "released": 1}]',
              p_tendered => 1000, p_discount => 500, p_discount_reason => 'Too much');
CALL sale_add(p_actor => 6, p_id => 999999999, p_payment_type => 'cash', p_customer_id => NULL,
              p_lines => '[{"product_id": 1, "quantity": 1, "unit_price": 300, "unit_cost": 240, "released": 1}]',
              p_tendered => 1000);                               -- an inactive account cannot act

-- 4. Transactions: a sale is the sale row plus its lines; the same product twice fails at the lines
--    and the sale row written before them is undone with it.
CALL sale_add(p_actor => 2, p_id => 999999999, p_payment_type => 'cash', p_customer_id => NULL,
              p_lines => '[{"product_id": 1, "quantity": 1, "unit_price": 300, "unit_cost": 240, "released": 1},
                           {"product_id": 1, "quantity": 1, "unit_price": 300, "unit_cost": 240, "released": 1}]',
              p_tendered => 1000);
SELECT count(*) AS sale_999999999_rows FROM sales WHERE id = 999999999;

-- 5. Least privilege: a cashier cannot run the owner's procedures.
CALL user_unlock(p_actor => 2, p_id => 3);

-- Who may run what.
SELECT p.proname AS procedure,
       has_function_privilege('okn_cashier', p.oid, 'EXECUTE') AS cashier,
       has_function_privilege('okn_inventory_billing', p.oid, 'EXECUTE') AS inventory_billing,
       has_function_privilege('okn_owner', p.oid, 'EXECUTE') AS owner
FROM pg_proc p
WHERE p.pronamespace = 'public'::regnamespace AND p.prokind = 'p' AND p.proname NOT LIKE '%sales_history'
ORDER BY 2, 3, 1;

RESET ROLE;
ROLLBACK;

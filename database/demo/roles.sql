-- Rubric 5: roles, GRANT and REVOKE, least privilege.
-- database/migrations/2026_12_15_000100_create_database_roles.php (+ …000500 for the procedures)
--
--   psql -h ::1 -U okaynauto -d okaynauto -f database/demo/roles.sql
\set ON_ERROR_ROLLBACK on
\set ECHO queries
SET timezone = 'Asia/Manila';   -- as the website does (config/database.php)

-- The roles: one login for the website, one group role per job, a read-only role for reporting tools.
SELECT r.rolname, r.rolcanlogin AS can_log_in,
       array(SELECT g.rolname || CASE WHEN m.inherit_option THEN '' ELSE ' (SET ROLE only)' END
             FROM pg_auth_members m JOIN pg_roles g ON g.oid = m.roleid WHERE m.member = r.oid) AS member_of
FROM pg_roles r WHERE r.rolname ~ '^(okn|okaynauto)' ORDER BY 1;

-- Table privileges: the website's roles only read; every write is a procedure.
SELECT grantee, string_agg(DISTINCT privilege_type, ', ') AS privileges, count(DISTINCT table_name) AS tables
FROM information_schema.role_table_grants
WHERE table_schema = 'public' AND grantee IN ('okn_app', 'okn_owner', 'okn_cashier', 'okn_inventory_billing', 'okn_readonly', 'PUBLIC')
GROUP BY grantee ORDER BY grantee;

-- Procedures per role (owner-only ones at the bottom).
SELECT count(*) FILTER (WHERE has_function_privilege('okn_cashier', p.oid, 'EXECUTE'))           AS cashier,
       count(*) FILTER (WHERE has_function_privilege('okn_inventory_billing', p.oid, 'EXECUTE')) AS inventory_billing,
       count(*) FILTER (WHERE has_function_privilege('okn_owner', p.oid, 'EXECUTE'))             AS owner,
       count(*) FILTER (WHERE has_function_privilege('public', p.oid, 'EXECUTE'))                AS everyone
FROM pg_proc p WHERE p.pronamespace = 'public'::regnamespace AND p.prokind = 'p';
SELECT p.proname AS owner_only
FROM pg_proc p
WHERE p.pronamespace = 'public'::regnamespace AND p.prokind = 'p'
  AND has_function_privilege('okn_owner', p.oid, 'EXECUTE') AND NOT has_function_privilege('okn_cashier', p.oid, 'EXECUTE')
ORDER BY 1;

-- Try it. Everything below is rolled back.
BEGIN;
SET ROLE okn_cashier;
SELECT count(*) AS cashier_can_read_sales FROM sales;
DELETE FROM sales WHERE id = 1;                        -- denied: no DELETE
CREATE TABLE sneaky (id int);                          -- denied: no CREATE on the schema
CALL setting_save(p_actor => 2, p_section => 'security', p_values => '{}');   -- denied: owner-only procedure
RESET ROLE;

SET ROLE okn_readonly;                                 -- a reporting tool
SELECT count(*) AS readonly_can_read_sales FROM sales;
CALL category_add(p_actor => 1, p_name => 'x');        -- denied: no procedures at all
RESET ROLE;
ROLLBACK;

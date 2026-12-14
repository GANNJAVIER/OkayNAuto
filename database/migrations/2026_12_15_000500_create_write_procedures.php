<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every INSERT, UPDATE and DELETE the website makes goes through a stored
 * procedure here; afterwards the website's roles may only SELECT from the
 * tables and EXECUTE the procedures their job needs.
 *
 * Each procedure:
 * - checks who is acting (an active user; the owner for owner-only work),
 * - validates its input and the record's state, and refuses with a message
 *   people read (SQLSTATE OKN01; the form field it belongs to in HINT, which
 *   App\Support\Procedure turns back into a form error),
 * - handles the database's own errors (a duplicate name, SKU or username)
 *   in an EXCEPTION block and answers in words,
 * - runs as one unit: it is called inside the service's transaction
 *   (DB::transaction()), so a refusal anywhere undoes the whole save.
 *
 * They are SECURITY DEFINER (they write with the table owner's rights) with a
 * fixed search_path; EXECUTE is revoked from PUBLIC and granted below.
 * Seeders, the history generator and migrations write as the owner and do not
 * use them.
 */
return new class extends Migration
{
    /** Signed-in staff of every role (each inherits okn_app). */
    private const STAFF = 'okn_owner, okn_cashier, okn_inventory_billing';

    public function up(): void
    {
        $sql = str_replace('{{definer}}', 'LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp', self::SQL);
        DB::unprepared($sql);

        foreach ($this->routines() as $signature => $roles) {
            DB::statement("REVOKE EXECUTE ON ROUTINE $signature FROM PUBLIC");
            if ($roles) {
                DB::statement("GRANT EXECUTE ON ROUTINE $signature TO $roles");
            }
        }

        // From now on the website writes only through the procedures.
        DB::unprepared(<<<'SQL'
            REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON ALL TABLES IN SCHEMA public FROM okn_app;
            REVOKE USAGE ON ALL SEQUENCES IN SCHEMA public FROM okn_app;
            SQL);
        $owner = DB::selectOne('SELECT current_user AS name')->name;
        DB::statement("ALTER DEFAULT PRIVILEGES FOR ROLE \"$owner\" IN SCHEMA public REVOKE INSERT, UPDATE, DELETE ON TABLES FROM okn_app");
        DB::statement("ALTER DEFAULT PRIVILEGES FOR ROLE \"$owner\" IN SCHEMA public REVOKE USAGE ON SEQUENCES FROM okn_app");
    }

    public function down(): void
    {
        $owner = DB::selectOne('SELECT current_user AS name')->name;
        DB::unprepared(<<<'SQL'
            GRANT INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO okn_app;
            REVOKE UPDATE, DELETE ON audit_logs, stock_movements, sign_in_attempts FROM okn_app;
            REVOKE INSERT, UPDATE, DELETE ON migrations FROM okn_app;
            GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO okn_app;
            SQL);
        DB::statement("ALTER DEFAULT PRIVILEGES FOR ROLE \"$owner\" IN SCHEMA public GRANT INSERT, UPDATE, DELETE ON TABLES TO okn_app");
        DB::statement("ALTER DEFAULT PRIVILEGES FOR ROLE \"$owner\" IN SCHEMA public GRANT USAGE ON SEQUENCES TO okn_app");

        foreach (array_reverse(array_keys($this->routines())) as $signature) {
            DB::statement("DROP ROUTINE IF EXISTS $signature");
        }
    }

    /**
     * Every routine with the roles that may run it (null: only other routines call it).
     *
     * @return array<string, ?string>
     */
    private function routines(): array
    {
        $owner = 'okn_owner';
        $staff = self::STAFF;
        $everyone = 'okn_app'; // also before signing in

        return [
            // Helpers, used inside the procedures only.
            'okn_fail(text, text)' => null,
            'okn_blank(text)' => null,
            'okn_money(numeric)' => null,
            'okn_actor(bigint, text)' => null,
            'okn_password_hash(text)' => null,
            'okn_check_product(text, text, bigint, text, numeric, integer, numeric, jsonb)' => null,
            'okn_check_supplier(text, text, text, jsonb)' => null,
            'okn_save_agents(bigint, jsonb)' => null,
            'okn_check_payment(numeric, text, text)' => null,

            'audit_log_add(bigint, text, text, text, text, text, jsonb, text, text, text)' => $everyone,
            'document_number_next(text, bigint)' => $staff,
            'row_lock(text, jsonb)' => $everyone,

            // Users and sign-in (sign-in runs before anyone is signed in).
            'sign_in_attempt_add(text, bigint, text, text, text)' => $everyone,
            'user_sign_in_failed(bigint, integer, boolean, integer)' => $everyone,
            'user_sign_in_succeeded(bigint, text, text)' => $everyone,
            'user_add(bigint, text, text, text, text, text, text, text, boolean, bigint)' => $owner,
            'user_change(bigint, bigint, text, text, text, text, text, text)' => $owner,
            'user_deactivate(bigint, bigint, text)' => $owner,
            'user_reactivate(bigint, bigint)' => $owner,
            'user_unlock(bigint, bigint)' => $owner,
            'user_password_set(bigint, bigint, text, boolean)' => $owner,
            'user_password_change_own(bigint, text)' => $staff,
            'setting_save(bigint, text, jsonb)' => $owner,
            'role_permission_save(bigint, text, text, text)' => $owner,

            // Inventory.
            'category_add(bigint, text)' => $staff,
            'product_add(bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, bigint)' => $owner,
            'product_change(bigint, bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, text, text)' => $owner,
            'product_delivered_cost(bigint, bigint, bigint, numeric, numeric, text, numeric)' => $staff,
            'stock_post(bigint, bigint, text, text, text, integer, numeric, text)' => $staff,
            'stock_count_add(bigint, bigint, text, boolean, text, jsonb)' => $staff,

            // Suppliers and purchasing.
            'supplier_add(bigint, text, text, text, text, text, text, text, text, jsonb, bigint)' => $staff,
            'supplier_change(bigint, bigint, text, text, text, text, text, text, text, jsonb)' => $staff,
            'supplier_status_set(bigint, bigint, text)' => $staff,
            'supplier_product_quote(bigint, bigint, bigint, numeric)' => $staff,
            'supplier_product_remove(bigint, bigint, bigint)' => $staff,
            'supplier_payment_add(bigint, bigint, bigint, date, numeric, text, text, text)' => $staff,
            'supplier_payment_void(bigint, bigint, text)' => $staff,
            'purchase_order_add(bigint, bigint, bigint, date, text, jsonb)' => $staff,
            'purchase_order_cancel(bigint, bigint, text)' => $staff,
            'delivery_add(bigint, bigint, bigint, timestamp, text, jsonb, text, date, numeric, text)' => $staff,
            'supplier_return_add(bigint, bigint, bigint, text, text, jsonb)' => $staff,
            'supplier_return_replaced(bigint, bigint)' => $staff,

            // Sales.
            'sale_add(bigint, bigint, text, bigint, jsonb, numeric, numeric, text, bigint, boolean)' => $staff,
            'sale_release(bigint, bigint, bigint, integer)' => $staff,
            'sale_cancel_request(bigint, bigint, text)' => $staff,
            'sale_cancel_decide(bigint, bigint, boolean, text)' => $owner,
            'sale_return_add(bigint, bigint, bigint, text, boolean, jsonb)' => $staff,

            // Customers and billing.
            'customer_add(bigint, text, text, text, text, text, bigint, bigint)' => $staff,
            'customer_change(bigint, bigint, text, text, text, text, text)' => $staff,
            'customer_credit_exception_allow(bigint, bigint)' => $owner,
            'customer_payment_add(bigint, bigint, bigint, date, numeric, text, text, text)' => $staff,
            'customer_payment_correct(bigint, bigint, numeric, text, text, text)' => $staff,
            'customer_payment_void(bigint, bigint, text)' => $staff,
            'customer_refund_add(bigint, bigint, numeric, text, text, text)' => $staff,
            'statement_correction_add(bigint, bigint, text, text, text, text)' => $owner,
        ];
    }

    private const SQL = <<<'SQL'
        -- ===================================================================
        -- Helpers
        -- ===================================================================

        -- Refuses with a message people read. p_field: the form field it belongs to.
        CREATE OR REPLACE FUNCTION okn_fail(p_message text, p_field text DEFAULT NULL) RETURNS void
        LANGUAGE plpgsql AS $$
        BEGIN
            RAISE EXCEPTION USING ERRCODE = 'OKN01', MESSAGE = p_message, HINT = coalesce(p_field, '');
        END $$;

        CREATE OR REPLACE FUNCTION okn_blank(p_value text) RETURNS text
        LANGUAGE sql IMMUTABLE AS $$ SELECT nullif(btrim(p_value), '') $$;

        CREATE OR REPLACE FUNCTION okn_money(p_amount numeric) RETURNS text
        LANGUAGE sql IMMUTABLE AS $$ SELECT '₱' || to_char(coalesce(p_amount, 0), 'FM999,999,999,990.00') $$;

        -- The user doing the work must be an active account (and the owner, when p_role says so).
        CREATE OR REPLACE FUNCTION okn_actor(p_user_id bigint, p_role text DEFAULT NULL) RETURNS bigint
        LANGUAGE plpgsql STABLE SET search_path = public, pg_temp AS $$
        DECLARE
            v_role text;
        BEGIN
            SELECT role INTO v_role FROM users WHERE id = p_user_id AND status = 'active';
            IF NOT FOUND THEN
                PERFORM okn_fail('Your account is not active: sign in again.');
            END IF;
            IF p_role IS NOT NULL AND v_role <> p_role THEN
                PERFORM okn_fail('Only the owner can do this.');
            END IF;
            RETURN p_user_id;
        END $$;

        -- Passwords are stored hashed (bcrypt or argon2) by the website, never as typed.
        CREATE OR REPLACE FUNCTION okn_password_hash(p_hash text) RETURNS text
        LANGUAGE plpgsql IMMUTABLE AS $$
        BEGIN
            IF p_hash IS NULL OR p_hash !~ '^\$(2[aby]|argon2i|argon2id)\$' THEN
                PERFORM okn_fail('A password must be stored hashed.', 'password');
            END IF;
            RETURN p_hash;
        END $$;

        -- ===================================================================
        -- Audit trail and document numbers
        -- ===================================================================

        CREATE OR REPLACE PROCEDURE audit_log_add(
            p_user_id bigint, p_module text, p_event text, p_action text,
            p_reference text DEFAULT NULL, p_description text DEFAULT NULL, p_changes jsonb DEFAULT NULL,
            p_reason text DEFAULT NULL, p_ip text DEFAULT NULL, p_device text DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            IF okn_blank(p_module) IS NULL OR okn_blank(p_action) IS NULL THEN
                PERFORM okn_fail('An audit entry needs a module and an action.');
            END IF;
            IF p_event NOT IN ('created', 'updated', 'voided', 'approved', 'rejected', 'security', 'system') THEN
                PERFORM okn_fail(format('Unknown audit event "%s".', p_event));
            END IF;
            IF p_changes IS NOT NULL AND jsonb_typeof(p_changes) <> 'array' THEN
                PERFORM okn_fail('The changes of an audit entry must be a list.');
            END IF;
            INSERT INTO audit_logs (at, user_id, module, event, action, reference, description, changes, reason, ip, device)
            VALUES (now(), p_user_id, left(p_module, 40), p_event, left(p_action, 120), left(p_reference, 80), p_description,
                    nullif(p_changes, '[]'::jsonb), left(p_reason, 500), left(p_ip, 45), left(p_device, 80));
        END $$;

        -- The next number of a document type (SR, OR, PAY, DR, …). The prefix's row stays
        -- locked until the saving transaction ends, so two saves never get the same number.
        CREATE OR REPLACE PROCEDURE document_number_next(p_prefix text, INOUT p_number bigint DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            IF p_prefix IS NULL OR p_prefix !~ '^[A-Z]{2,4}$' THEN
                PERFORM okn_fail(format('Unknown document type "%s".', p_prefix));
            END IF;
            INSERT INTO document_sequences (prefix, last_number) VALUES (p_prefix, 1)
            ON CONFLICT (prefix) DO UPDATE SET last_number = document_sequences.last_number + 1
            RETURNING last_number INTO p_number;
        END $$;

        -- Locks rows for the rest of the caller's transaction (SELECT … FOR UPDATE needs the
        -- UPDATE privilege, which the website no longer has; a lock belongs to the transaction,
        -- not to who took it). In id order, so two saves never wait for each other in a circle.
        -- p_ids: a JSON list of ids; null locks every row (the few suppliers, to number a new one).
        CREATE OR REPLACE PROCEDURE row_lock(p_table text, p_ids jsonb DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            IF p_table NOT IN ('users', 'customers', 'customer_payments', 'products', 'purchase_orders', 'sales',
                               'suppliers', 'supplier_invoices', 'supplier_payments', 'supplier_returns') THEN
                PERFORM okn_fail(format('Rows of %s cannot be locked.', p_table));
            END IF;
            IF p_ids IS NOT NULL AND jsonb_typeof(p_ids) <> 'array' THEN PERFORM okn_fail('Give the ids as a list.'); END IF;
            EXECUTE format('SELECT 1 FROM %I WHERE $1 IS NULL OR id IN (SELECT jsonb_array_elements_text($1)::bigint) ORDER BY id FOR UPDATE', p_table)
            USING p_ids;
        END $$;

        -- ===================================================================
        -- Users and sign-in
        -- ===================================================================

        CREATE OR REPLACE PROCEDURE sign_in_attempt_add(p_username text, p_user_id bigint, p_result text, p_ip text, p_device text)
        {{definer}} AS $$
        BEGIN
            IF p_result NOT IN ('success', 'wrong_password', 'locked', 'blocked') THEN
                PERFORM okn_fail(format('Unknown sign-in result "%s".', p_result));
            END IF;
            INSERT INTO sign_in_attempts (user_id, username, result, ip, device, at)
            VALUES (p_user_id, left(coalesce(p_username, ''), 50), p_result, left(p_ip, 45), left(p_device, 80), now());
        END $$;

        -- A wrong password: counts towards the lock; locks the account at p_max in a row.
        CREATE OR REPLACE PROCEDURE user_sign_in_failed(p_user_id bigint, p_max integer,
            INOUT p_locked boolean DEFAULT NULL, INOUT p_attempts integer DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            IF p_max IS NULL OR p_max < 1 THEN
                PERFORM okn_fail('The number of wrong passwords before locking must be at least 1.');
            END IF;
            UPDATE users SET failed_attempts = failed_attempts + 1,
                             status = CASE WHEN failed_attempts + 1 >= p_max THEN 'locked' ELSE status END,
                             locked_at = CASE WHEN failed_attempts + 1 >= p_max THEN now() ELSE locked_at END,
                             updated_at = now()
            WHERE id = p_user_id AND status = 'active'
            RETURNING failed_attempts, status = 'locked' INTO p_attempts, p_locked;
            IF NOT FOUND THEN
                PERFORM okn_fail('No active account with that username.');
            END IF;
        END $$;

        CREATE OR REPLACE PROCEDURE user_sign_in_succeeded(p_user_id bigint, p_device text, p_password_hash text DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            UPDATE users SET failed_attempts = 0, last_login_at = now(), last_login_device = left(p_device, 80),
                             password = CASE WHEN p_password_hash IS NULL THEN password ELSE okn_password_hash(p_password_hash) END,
                             updated_at = now()
            WHERE id = p_user_id AND status = 'active';
            IF NOT FOUND THEN
                PERFORM okn_fail('This account cannot sign in.');
            END IF;
        END $$;

        CREATE OR REPLACE PROCEDURE user_add(p_actor bigint, p_name text, p_username text, p_role text,
            p_phone text, p_email text, p_notes text, p_password_hash text, p_must_change boolean, INOUT p_id bigint DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the full name.', 'name'); END IF;
            IF okn_blank(p_username) IS NULL THEN PERFORM okn_fail('Enter a username.', 'username'); END IF;
            IF p_role NOT IN ('owner', 'cashier', 'inventory_billing') THEN PERFORM okn_fail('Choose a role.', 'role'); END IF;
            BEGIN
                INSERT INTO users (name, username, role, status, phone, email, notes, password, must_change_password,
                                   created_by, created_at, updated_at)
                VALUES (btrim(p_name), lower(btrim(p_username)), p_role, 'active', okn_blank(p_phone), okn_blank(p_email),
                        okn_blank(p_notes), okn_password_hash(p_password_hash), coalesce(p_must_change, true), p_actor, now(), now())
                RETURNING id INTO p_id;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('This username is already taken.', 'username');
            END;
        END $$;

        CREATE OR REPLACE PROCEDURE user_change(p_actor bigint, p_id bigint, p_name text, p_username text, p_role text,
            p_phone text, p_email text, p_notes text)
        {{definer}} AS $$
        DECLARE
            v_user users;
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            SELECT * INTO v_user FROM users WHERE id = p_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That user does not exist.'); END IF;
            IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the full name.', 'name'); END IF;
            IF okn_blank(p_username) IS NULL THEN PERFORM okn_fail('Enter a username.', 'username'); END IF;
            IF p_role NOT IN ('owner', 'cashier', 'inventory_billing') THEN PERFORM okn_fail('Choose a role.', 'role'); END IF;
            IF v_user.role = 'owner' AND p_role <> 'owner' AND v_user.status = 'active'
               AND NOT EXISTS (SELECT 1 FROM users WHERE role = 'owner' AND status = 'active' AND id <> p_id) THEN
                PERFORM okn_fail('This is the only active owner: the role cannot change.', 'role');
            END IF;
            BEGIN
                UPDATE users SET name = btrim(p_name), username = lower(btrim(p_username)), role = p_role,
                                 phone = okn_blank(p_phone), email = okn_blank(p_email), notes = okn_blank(p_notes), updated_at = now()
                WHERE id = p_id;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('This username is already taken.', 'username');
            END;
        END $$;

        CREATE OR REPLACE PROCEDURE user_deactivate(p_actor bigint, p_id bigint, p_reason text)
        {{definer}} AS $$
        DECLARE
            v_user users;
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            SELECT * INTO v_user FROM users WHERE id = p_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That user does not exist.'); END IF;
            IF v_user.status = 'inactive' THEN PERFORM okn_fail('This account is already inactive.'); END IF;
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            IF p_id = p_actor THEN PERFORM okn_fail('You cannot deactivate your own account.'); END IF;
            IF v_user.role = 'owner' AND NOT EXISTS (SELECT 1 FROM users WHERE role = 'owner' AND status = 'active' AND id <> p_id) THEN
                PERFORM okn_fail('This is the only active owner: it cannot be deactivated.');
            END IF;
            UPDATE users SET status = 'inactive', deactivated_at = now(), deactivated_by = p_actor,
                             deactivation_reason = left(btrim(p_reason), 255), updated_at = now()
            WHERE id = p_id;
        END $$;

        CREATE OR REPLACE PROCEDURE user_reactivate(p_actor bigint, p_id bigint)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            UPDATE users SET status = 'active', failed_attempts = 0, locked_at = NULL, deactivated_at = NULL,
                             deactivated_by = NULL, deactivation_reason = NULL, updated_at = now()
            WHERE id = p_id AND status = 'inactive';
            IF NOT FOUND THEN PERFORM okn_fail('Only an inactive account can be reactivated.'); END IF;
        END $$;

        CREATE OR REPLACE PROCEDURE user_unlock(p_actor bigint, p_id bigint)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            UPDATE users SET status = 'active', failed_attempts = 0, locked_at = NULL, updated_at = now()
            WHERE id = p_id AND status = 'locked';
            IF NOT FOUND THEN PERFORM okn_fail('Only a locked account can be unlocked.'); END IF;
        END $$;

        -- The owner sets a temporary password; a locked account is unlocked too.
        CREATE OR REPLACE PROCEDURE user_password_set(p_actor bigint, p_id bigint, p_password_hash text, p_must_change boolean)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            UPDATE users SET password = okn_password_hash(p_password_hash), must_change_password = coalesce(p_must_change, true),
                             password_changed_at = now(), failed_attempts = 0, locked_at = NULL, status = 'active', updated_at = now()
            WHERE id = p_id;
            IF NOT FOUND THEN PERFORM okn_fail('That user does not exist.'); END IF;
        END $$;

        CREATE OR REPLACE PROCEDURE user_password_change_own(p_user_id bigint, p_password_hash text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_user_id);
            UPDATE users SET password = okn_password_hash(p_password_hash), must_change_password = false,
                             password_changed_at = now(), updated_at = now()
            WHERE id = p_user_id;
        END $$;

        CREATE OR REPLACE PROCEDURE setting_save(p_actor bigint, p_section text, p_values jsonb)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            IF p_section IS NULL OR p_section !~ '^[a-z_]{2,20}$' THEN PERFORM okn_fail('Unknown settings section.'); END IF;
            IF p_values IS NULL OR jsonb_typeof(p_values) <> 'object' THEN PERFORM okn_fail('Settings must be a set of values.'); END IF;
            INSERT INTO settings (section, values, updated_by, updated_at) VALUES (p_section, p_values, p_actor, now())
            ON CONFLICT (section) DO UPDATE SET values = EXCLUDED.values, updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
        END $$;

        CREATE OR REPLACE PROCEDURE role_permission_save(p_actor bigint, p_role text, p_permission text, p_level text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            IF p_role NOT IN ('cashier', 'inventory_billing') THEN PERFORM okn_fail('Only the cashier and inventory/billing roles can be changed.'); END IF;
            IF p_level NOT IN ('allowed', 'approval', 'none') THEN PERFORM okn_fail(format('Unknown access level "%s".', p_level)); END IF;
            IF okn_blank(p_permission) IS NULL THEN PERFORM okn_fail('Unknown permission.'); END IF;
            INSERT INTO role_permissions (role, permission, level, updated_by, updated_at) VALUES (p_role, p_permission, p_level, p_actor, now())
            ON CONFLICT (role, permission) DO UPDATE SET level = EXCLUDED.level, updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
        END $$;

        -- ===================================================================
        -- Inventory
        -- ===================================================================

        CREATE OR REPLACE PROCEDURE category_add(p_actor bigint, p_name text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the category name.', 'name'); END IF;
            BEGIN
                INSERT INTO categories (name, created_by, created_at, updated_at) VALUES (btrim(p_name), p_actor, now(), now());
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('This category already exists.', 'name');
            END;
        END $$;

        -- Checks a product's details and its packs (1 box = 12 pieces).
        CREATE OR REPLACE FUNCTION okn_check_product(p_sku text, p_name text, p_category_id bigint, p_unit text,
            p_cost numeric, p_markup integer, p_price numeric, p_conversions jsonb) RETURNS void
        LANGUAGE plpgsql STABLE SET search_path = public, pg_temp AS $$
        BEGIN
            IF okn_blank(p_sku) IS NULL THEN PERFORM okn_fail('Enter the SKU.', 'sku'); END IF;
            IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the product name.', 'name'); END IF;
            IF okn_blank(p_unit) IS NULL THEN PERFORM okn_fail('Enter the unit.', 'unit'); END IF;
            IF NOT EXISTS (SELECT 1 FROM categories WHERE id = p_category_id) THEN PERFORM okn_fail('Choose a category.', 'category'); END IF;
            IF p_cost IS NULL OR p_cost < 0 THEN PERFORM okn_fail('The cost cannot be negative.', 'cost'); END IF;
            IF p_markup IS NULL OR p_markup < 0 OR p_markup > 1000 THEN PERFORM okn_fail('The markup must be from 0 to 1000%.', 'markup'); END IF;
            IF p_price IS NULL OR p_price < p_cost THEN PERFORM okn_fail('The selling price cannot be below the cost.', 'markup'); END IF;
            IF EXISTS (SELECT 1 FROM jsonb_to_recordset(coalesce(p_conversions, '[]')) AS c(unit text, quantity integer)
                       WHERE okn_blank(c.unit) IS NULL OR c.quantity IS NULL OR c.quantity < 2) THEN
                PERFORM okn_fail('Every pack needs a unit and a quantity of at least 2.', 'conversions');
            END IF;
        END $$;

        CREATE OR REPLACE PROCEDURE product_add(p_actor bigint, p_sku text, p_name text, p_category_id bigint, p_brand text,
            p_unit text, p_cost numeric, p_markup integer, p_price numeric, p_conversions jsonb, INOUT p_id bigint DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            PERFORM okn_check_product(p_sku, p_name, p_category_id, p_unit, p_cost, p_markup, p_price, p_conversions);
            BEGIN
                INSERT INTO products (sku, name, category_id, brand, unit, cost, markup, stock, created_by, updated_by, created_at, updated_at)
                VALUES (btrim(p_sku), btrim(p_name), p_category_id, okn_blank(p_brand), btrim(p_unit), round(p_cost, 2), p_markup, 0,
                        p_actor, p_actor, now(), now())
                RETURNING id INTO p_id;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('Another product already uses this SKU.', 'sku');
            END;
            INSERT INTO product_conversions (product_id, unit, quantity)
            SELECT p_id, btrim(c.unit), c.quantity FROM ROWS FROM (jsonb_to_recordset(coalesce(p_conversions, '[]')) AS (unit text, quantity integer)) WITH ORDINALITY AS c(unit, quantity, n) ORDER BY n;
            INSERT INTO product_prices (product_id, at, change, note, cost, markup, price, user_id)
            VALUES (p_id, now(), 'Product added', NULL, round(p_cost, 2), p_markup, p_price, p_actor);
        END $$;

        -- p_price_change: what the price history entry says ("Cost changed"); null when cost and markup stay.
        CREATE OR REPLACE PROCEDURE product_change(p_actor bigint, p_id bigint, p_sku text, p_name text, p_category_id bigint,
            p_brand text, p_unit text, p_cost numeric, p_markup integer, p_price numeric, p_conversions jsonb,
            p_price_change text DEFAULT NULL, p_price_note text DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            PERFORM 1 FROM products WHERE id = p_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That product does not exist.'); END IF;
            PERFORM okn_check_product(p_sku, p_name, p_category_id, p_unit, p_cost, p_markup, p_price, p_conversions);
            BEGIN
                UPDATE products SET sku = btrim(p_sku), name = btrim(p_name), category_id = p_category_id, brand = okn_blank(p_brand),
                                    unit = btrim(p_unit), cost = round(p_cost, 2), markup = p_markup, updated_by = p_actor, updated_at = now()
                WHERE id = p_id;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('Another product already uses this SKU.', 'sku');
            END;
            DELETE FROM product_conversions WHERE product_id = p_id;
            INSERT INTO product_conversions (product_id, unit, quantity)
            SELECT p_id, btrim(c.unit), c.quantity FROM ROWS FROM (jsonb_to_recordset(coalesce(p_conversions, '[]')) AS (unit text, quantity integer)) WITH ORDINALITY AS c(unit, quantity, n) ORDER BY n;
            IF p_price_change IS NOT NULL THEN
                INSERT INTO product_prices (product_id, at, change, note, cost, markup, price, user_id)
                VALUES (p_id, now(), left(p_price_change, 40), left(p_price_note, 255), round(p_cost, 2), p_markup, p_price, p_actor);
            END IF;
        END $$;

        -- A delivery at a new cost: the product takes the delivered cost (the markup stays, so
        -- the price follows). Only a cost that a line of that delivery shows is accepted.
        CREATE OR REPLACE PROCEDURE product_delivered_cost(p_actor bigint, p_delivery_id bigint, p_product_id bigint,
            p_cost numeric, p_price numeric, p_note text, INOUT p_old_cost numeric DEFAULT NULL)
        {{definer}} AS $$
        DECLARE
            v_markup integer;
        BEGIN
            PERFORM okn_actor(p_actor);
            IF NOT EXISTS (SELECT 1 FROM delivery_lines WHERE delivery_id = p_delivery_id AND product_id = p_product_id
                           AND unit_cost = round(p_cost, 2) AND accepted > 0) THEN
                PERFORM okn_fail('A product''s cost changes only with a delivery at that cost.');
            END IF;
            SELECT cost, markup INTO p_old_cost, v_markup FROM products WHERE id = p_product_id FOR UPDATE;
            IF p_price IS NULL OR p_price < p_cost THEN PERFORM okn_fail('The selling price cannot be below the cost.'); END IF;
            IF abs(p_old_cost - p_cost) >= 0.005 THEN
                UPDATE products SET cost = round(p_cost, 2), updated_by = p_actor, updated_at = now() WHERE id = p_product_id;
                INSERT INTO product_prices (product_id, at, change, note, cost, markup, price, user_id)
                VALUES (p_product_id, now(), 'Cost changed', left(p_note, 255), round(p_cost, 2), v_markup, p_price, p_actor);
            END IF;
        END $$;

        -- One stock movement. The trigger stock_movement_apply changes the stock and refuses
        -- to go below zero; in: positive, out: negative, adjustment: either.
        CREATE OR REPLACE PROCEDURE stock_post(p_actor bigint, p_product_id bigint, p_type text, p_source text,
            p_reference text, p_quantity integer, p_unit_cost numeric DEFAULT NULL, p_notes text DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF NOT EXISTS (SELECT 1 FROM products WHERE id = p_product_id) THEN PERFORM okn_fail('That product does not exist.', 'product_id'); END IF;
            IF p_type NOT IN ('stock_in', 'stock_out', 'adjustment') THEN PERFORM okn_fail(format('Unknown movement type "%s".', p_type)); END IF;
            IF p_quantity IS NULL OR p_quantity = 0
               OR (p_type = 'stock_in' AND p_quantity < 0) OR (p_type = 'stock_out' AND p_quantity > 0) THEN
                PERFORM okn_fail('Enter a quantity other than zero (in: more, out: less).', 'quantity');
            END IF;
            IF okn_blank(p_source) IS NULL OR okn_blank(p_reference) IS NULL THEN PERFORM okn_fail('A stock movement needs a source and a reference.'); END IF;
            IF p_unit_cost IS NOT NULL AND p_unit_cost < 0 THEN PERFORM okn_fail('The cost cannot be negative.'); END IF;
            INSERT INTO stock_movements (product_id, at, type, source, reference, quantity, unit_cost, notes, user_id)
            VALUES (p_product_id, now(), p_type, left(p_source, 40), left(p_reference, 40), p_quantity, p_unit_cost, left(p_notes, 255), p_actor);
        END $$;

        -- A count sheet: every product on it with the stock recorded now and what was counted.
        -- The variances are posted separately (stock_post), when the count is complete.
        CREATE OR REPLACE PROCEDURE stock_count_add(p_actor bigint, p_id bigint, p_scope text, p_complete boolean, p_notes text, p_lines jsonb)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('There are no products to count.', 'counted'); END IF;
            IF EXISTS (SELECT 1 FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, recorded integer, counted integer, unit_cost numeric)
                       WHERE l.counted < 0) THEN
                PERFORM okn_fail('A counted quantity cannot be negative.', 'counted');
            END IF;
            INSERT INTO stock_counts (id, date, scope, counted_by, status, started_at, completed_at, notes)
            VALUES (p_id, current_date, left(coalesce(okn_blank(p_scope), 'All products'), 120), p_actor,
                    CASE WHEN p_complete THEN 'completed' ELSE 'in_progress' END, now(), CASE WHEN p_complete THEN now() END, left(okn_blank(p_notes), 255));
            INSERT INTO stock_count_lines (stock_count_id, product_id, recorded, counted, unit_cost)
            SELECT p_id, l.product_id, l.recorded, l.counted, l.unit_cost
            FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, recorded integer, counted integer, unit_cost numeric)) WITH ORDINALITY AS l(product_id, recorded, counted, unit_cost, n) ORDER BY n;
        END $$;

        -- ===================================================================
        -- Suppliers and purchasing
        -- ===================================================================

        CREATE OR REPLACE FUNCTION okn_check_supplier(p_name text, p_payment_term text, p_phone text, p_agents jsonb) RETURNS void
        LANGUAGE plpgsql IMMUTABLE AS $$
        BEGIN
            IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the supplier name.', 'name'); END IF;
            IF p_payment_term NOT IN ('net30', 'net60', 'net90', 'net120') THEN PERFORM okn_fail('Choose the payment terms.', 'payment_term'); END IF;
            IF okn_blank(p_phone) IS NULL THEN PERFORM okn_fail('Enter the phone number.', 'phone'); END IF;
            IF (SELECT count(*) FROM jsonb_to_recordset(coalesce(p_agents, '[]')) AS a(is_primary boolean) WHERE a.is_primary) > 1 THEN
                PERFORM okn_fail('Only one agent can be the primary contact.', 'agents');
            END IF;
            IF EXISTS (SELECT 1 FROM jsonb_to_recordset(coalesce(p_agents, '[]')) AS a(name text) WHERE okn_blank(a.name) IS NULL) THEN
                PERFORM okn_fail('Every agent needs a name.', 'agents');
            END IF;
        END $$;

        CREATE OR REPLACE FUNCTION okn_save_agents(p_supplier_id bigint, p_agents jsonb) RETURNS void
        LANGUAGE sql SET search_path = public, pg_temp AS $$
            DELETE FROM supplier_agents WHERE supplier_id = p_supplier_id;
            INSERT INTO supplier_agents (supplier_id, name, role, phone, messenger, is_primary, position)
            SELECT p_supplier_id, btrim(a.name), okn_blank(a.role), okn_blank(a.phone), okn_blank(a.messenger),
                   coalesce(a.is_primary, false), (a.n - 1)::smallint
            FROM ROWS FROM (jsonb_to_recordset(coalesce(p_agents, '[]')) AS (name text, role text, phone text, messenger text, is_primary boolean)) WITH ORDINALITY AS a(name, role, phone, messenger, is_primary, n)
            ORDER BY a.n;
        $$;

        CREATE OR REPLACE PROCEDURE supplier_add(p_actor bigint, p_code text, p_name text, p_payment_term text, p_phone text,
            p_email text, p_address text, p_tin text, p_notes text, p_agents jsonb, INOUT p_id bigint DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            PERFORM okn_check_supplier(p_name, p_payment_term, p_phone, p_agents);
            IF p_code IS NULL OR p_code !~ '^SUP-[A-Z]+$' THEN PERFORM okn_fail('A supplier code looks like SUP-A.'); END IF;
            BEGIN
                INSERT INTO suppliers (code, name, payment_term, status, phone, email, address, tin, since, notes,
                                       created_by, updated_by, created_at, updated_at)
                VALUES (p_code, btrim(p_name), p_payment_term, 'active', btrim(p_phone), okn_blank(p_email), okn_blank(p_address),
                        okn_blank(p_tin), current_date, okn_blank(p_notes), p_actor, p_actor, now(), now())
                RETURNING id INTO p_id;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('A supplier with this name or code already exists.', 'name');
            END;
            PERFORM okn_save_agents(p_id, p_agents);
        END $$;

        CREATE OR REPLACE PROCEDURE supplier_change(p_actor bigint, p_id bigint, p_name text, p_payment_term text, p_phone text,
            p_email text, p_address text, p_tin text, p_notes text, p_agents jsonb)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            PERFORM okn_check_supplier(p_name, p_payment_term, p_phone, p_agents);
            BEGIN
                UPDATE suppliers SET name = btrim(p_name), payment_term = p_payment_term, phone = btrim(p_phone), email = okn_blank(p_email),
                                     address = okn_blank(p_address), tin = okn_blank(p_tin), notes = okn_blank(p_notes),
                                     updated_by = p_actor, updated_at = now()
                WHERE id = p_id;
                IF NOT FOUND THEN PERFORM okn_fail('That supplier does not exist.'); END IF;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('A supplier with this name already exists.', 'name');
            END;
            PERFORM okn_save_agents(p_id, p_agents);
        END $$;

        CREATE OR REPLACE PROCEDURE supplier_status_set(p_actor bigint, p_id bigint, p_status text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF p_status NOT IN ('active', 'inactive') THEN PERFORM okn_fail('A supplier is active or inactive.'); END IF;
            UPDATE suppliers SET status = p_status, updated_by = p_actor, updated_at = now() WHERE id = p_id;
            IF NOT FOUND THEN PERFORM okn_fail('That supplier does not exist.'); END IF;
        END $$;

        CREATE OR REPLACE PROCEDURE supplier_product_quote(p_actor bigint, p_supplier_id bigint, p_product_id bigint, p_cost numeric)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF p_cost IS NULL OR p_cost <= 0 THEN PERFORM okn_fail('Enter a cost above zero.', 'cost'); END IF;
            IF NOT EXISTS (SELECT 1 FROM suppliers WHERE id = p_supplier_id) THEN PERFORM okn_fail('That supplier does not exist.'); END IF;
            IF NOT EXISTS (SELECT 1 FROM products WHERE id = p_product_id) THEN PERFORM okn_fail('Choose a product.', 'product_id'); END IF;
            INSERT INTO supplier_products (supplier_id, product_id, quoted_cost, quoted_on, removed_at, updated_by, updated_at)
            VALUES (p_supplier_id, p_product_id, round(p_cost, 2), current_date, NULL, p_actor, now())
            ON CONFLICT (supplier_id, product_id) DO UPDATE SET quoted_cost = EXCLUDED.quoted_cost, quoted_on = EXCLUDED.quoted_on,
                removed_at = NULL, updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
        END $$;

        CREATE OR REPLACE PROCEDURE supplier_product_remove(p_actor bigint, p_supplier_id bigint, p_product_id bigint)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            INSERT INTO supplier_products (supplier_id, product_id, removed_at, updated_by, updated_at)
            VALUES (p_supplier_id, p_product_id, now(), p_actor, now())
            ON CONFLICT (supplier_id, product_id) DO UPDATE SET removed_at = EXCLUDED.removed_at,
                updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
        END $$;

        -- A check paid against a supplier invoice: never more than what is not paid yet.
        CREATE OR REPLACE PROCEDURE supplier_payment_add(p_actor bigint, p_id bigint, p_invoice_id bigint, p_paid_on date,
            p_amount numeric, p_method text, p_reference text, p_note text)
        {{definer}} AS $$
        DECLARE
            v_left numeric;
        BEGIN
            PERFORM okn_actor(p_actor);
            SELECT i.amount - coalesce((SELECT sum(p.amount) FROM supplier_payments p WHERE p.supplier_invoice_id = i.id AND p.status = 'posted'), 0)
            INTO v_left FROM supplier_invoices i WHERE i.id = p_invoice_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That invoice does not exist.'); END IF;
            IF p_amount IS NULL OR p_amount <= 0 THEN PERFORM okn_fail('Enter an amount above zero.', 'amount'); END IF;
            IF p_amount > v_left THEN PERFORM okn_fail(format('The amount cannot be more than the balance of %s.', okn_money(v_left)), 'amount'); END IF;
            IF okn_blank(p_method) IS NULL THEN PERFORM okn_fail('Choose how it was paid.', 'method'); END IF;
            IF okn_blank(p_reference) IS NULL THEN PERFORM okn_fail('Enter the check or reference number.', 'reference'); END IF;
            INSERT INTO supplier_payments (id, supplier_invoice_id, paid_on, amount, method, reference, note, recorded_by, recorded_at, status)
            VALUES (p_id, p_invoice_id, p_paid_on, round(p_amount, 2), p_method, btrim(p_reference), left(okn_blank(p_note), 255), p_actor, now(), 'posted');
        END $$;

        CREATE OR REPLACE PROCEDURE supplier_payment_void(p_actor bigint, p_id bigint, p_reason text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            UPDATE supplier_payments SET status = 'voided', voided_at = now(), voided_by = p_actor, void_reason = left(btrim(p_reason), 255)
            WHERE id = p_id AND status = 'posted';
            IF NOT FOUND THEN PERFORM okn_fail('Only a posted payment can be voided.', 'reason'); END IF;
        END $$;

        CREATE OR REPLACE PROCEDURE purchase_order_add(p_actor bigint, p_id bigint, p_supplier_id bigint, p_expected date, p_notes text, p_lines jsonb)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF NOT EXISTS (SELECT 1 FROM suppliers WHERE id = p_supplier_id AND status = 'active') THEN
                PERFORM okn_fail('Choose an active supplier.', 'supplier_id');
            END IF;
            IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('Add at least one product.', 'lines'); END IF;
            IF EXISTS (SELECT 1 FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, quantity integer, unit_cost numeric)
                       WHERE l.quantity IS NULL OR l.quantity < 1 OR l.unit_cost IS NULL OR l.unit_cost < 0
                          OR NOT EXISTS (SELECT 1 FROM products p WHERE p.id = l.product_id)) THEN
                PERFORM okn_fail('Every line needs a product, a quantity of at least 1 and a cost.', 'lines');
            END IF;
            IF p_expected IS NOT NULL AND p_expected < current_date THEN PERFORM okn_fail('The expected date cannot be in the past.', 'expected'); END IF;
            INSERT INTO purchase_orders (id, supplier_id, date, ordered_at, expected, notes, ordered_by)
            VALUES (p_id, p_supplier_id, current_date, now(), p_expected, left(okn_blank(p_notes), 500), p_actor);
            BEGIN
                INSERT INTO purchase_order_lines (purchase_order_id, product_id, quantity, unit_cost)
                SELECT p_id, l.product_id, l.quantity, round(l.unit_cost, 2)
                FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, quantity integer, unit_cost numeric)) WITH ORDINALITY AS l(product_id, quantity, unit_cost, n) ORDER BY n;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('A product is on the order twice.', 'lines');
            END;
        END $$;

        -- Cancels what has not arrived yet (all of it, or the rest).
        CREATE OR REPLACE PROCEDURE purchase_order_cancel(p_actor bigint, p_id bigint, p_reason text)
        {{definer}} AS $$
        DECLARE
            v_order purchase_orders;
        BEGIN
            PERFORM okn_actor(p_actor);
            SELECT * INTO v_order FROM purchase_orders WHERE id = p_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That purchase order does not exist.'); END IF;
            IF v_order.cancelled_at IS NOT NULL THEN PERFORM okn_fail('This purchase order is already cancelled.', 'reason'); END IF;
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            IF NOT EXISTS (
                SELECT 1 FROM purchase_order_lines l
                WHERE l.purchase_order_id = p_id
                  AND l.quantity > coalesce((SELECT sum(dl.accepted + dl.rejected) FROM delivery_lines dl JOIN deliveries d ON d.id = dl.delivery_id
                                             WHERE d.purchase_order_id = p_id AND dl.product_id = l.product_id), 0)) THEN
                PERFORM okn_fail('Everything on this order has arrived: there is nothing left to cancel.', 'reason');
            END IF;
            UPDATE purchase_orders SET cancelled_at = now(), cancelled_by = p_actor, cancel_reason = left(btrim(p_reason), 255) WHERE id = p_id;
        END $$;

        -- A delivery against an open order, with the supplier's invoice. No more than is still to come.
        CREATE OR REPLACE PROCEDURE delivery_add(p_actor bigint, p_id bigint, p_order_id bigint, p_received_at timestamp, p_notes text,
            p_lines jsonb, p_invoice text, p_invoice_date date, p_invoice_amount numeric, p_adjustment_note text)
        {{definer}} AS $$
        DECLARE
            v_order purchase_orders;
            v_bad record;
        BEGIN
            PERFORM okn_actor(p_actor);
            SELECT * INTO v_order FROM purchase_orders WHERE id = p_order_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That purchase order does not exist.'); END IF;
            IF v_order.cancelled_at IS NOT NULL THEN PERFORM okn_fail('This purchase order was cancelled: it is not waiting for a delivery.', 'lines'); END IF;
            IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('Enter what arrived.', 'lines'); END IF;
            IF okn_blank(p_invoice) IS NULL THEN PERFORM okn_fail('Enter the supplier''s invoice number.', 'invoice'); END IF;
            IF p_invoice_amount IS NULL OR p_invoice_amount < 0 THEN PERFORM okn_fail('Enter the invoice total.', 'invoice_total'); END IF;

            SELECT l.product_id, coalesce(o.quantity, 0) - coalesce(got.qty, 0) AS still, l.accepted, l.rejected, l.reject_reason, l.unit_cost
            INTO v_bad
            FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, accepted integer, rejected integer, reject_reason text, unit_cost numeric)
            LEFT JOIN purchase_order_lines o ON o.purchase_order_id = p_order_id AND o.product_id = l.product_id
            LEFT JOIN LATERAL (SELECT sum(dl.accepted + dl.rejected) AS qty FROM delivery_lines dl JOIN deliveries d ON d.id = dl.delivery_id
                               WHERE d.purchase_order_id = p_order_id AND dl.product_id = l.product_id) got ON true
            WHERE o.id IS NULL OR l.accepted < 0 OR l.rejected < 0 OR l.accepted + l.rejected < 1
               OR l.accepted + l.rejected > coalesce(o.quantity, 0) - coalesce(got.qty, 0)
               OR (l.rejected > 0 AND l.reject_reason NOT IN ('damaged', 'wrong_item', 'expired'))
               OR l.unit_cost IS NULL OR l.unit_cost < 0
            LIMIT 1;
            IF FOUND THEN
                PERFORM okn_fail(CASE WHEN v_bad.still IS NULL OR v_bad.still <= 0 AND v_bad.accepted + v_bad.rejected > 0
                                      THEN 'A product arrived that is not still to come on this order.'
                                      WHEN v_bad.accepted + v_bad.rejected > v_bad.still THEN format('Only %s still to come.', v_bad.still)
                                      WHEN v_bad.rejected > 0 AND v_bad.reject_reason NOT IN ('damaged', 'wrong_item', 'expired') THEN 'Say why items were rejected.'
                                      ELSE 'Every line needs an accepted or rejected quantity and a cost.' END,
                                 format('lines.%s.accepted', v_bad.product_id));
            END IF;

            INSERT INTO deliveries (id, purchase_order_id, received_at, received_by, notes)
            VALUES (p_id, p_order_id, p_received_at, p_actor, left(okn_blank(p_notes), 500));
            INSERT INTO delivery_lines (delivery_id, product_id, accepted, rejected, reject_reason, unit_cost)
            SELECT p_id, l.product_id, l.accepted, l.rejected, CASE WHEN l.rejected > 0 THEN l.reject_reason END, round(l.unit_cost, 2)
            FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, accepted integer, rejected integer, reject_reason text, unit_cost numeric)) WITH ORDINALITY AS l(product_id, accepted, rejected, reject_reason, unit_cost, n)
            ORDER BY n;
            INSERT INTO supplier_invoices (delivery_id, supplier_id, invoice, invoice_date, amount, adjustment_note)
            VALUES (p_id, v_order.supplier_id, btrim(p_invoice), p_invoice_date, round(p_invoice_amount, 2), left(okn_blank(p_adjustment_note), 120));
        END $$;

        -- Items sent back from a delivery: no more than were accepted and not returned yet.
        CREATE OR REPLACE PROCEDURE supplier_return_add(p_actor bigint, p_id bigint, p_delivery_id bigint, p_resolution text, p_reason text, p_lines jsonb)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF NOT EXISTS (SELECT 1 FROM deliveries WHERE id = p_delivery_id) THEN PERFORM okn_fail('That delivery does not exist.'); END IF;
            IF p_resolution NOT IN ('replacement', 'credit') THEN PERFORM okn_fail('Choose replacement or credit.', 'resolution'); END IF;
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('Choose what goes back.', 'items'); END IF;
            IF EXISTS (
                SELECT 1 FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, quantity integer, unit_cost numeric)
                LEFT JOIN delivery_lines dl ON dl.delivery_id = p_delivery_id AND dl.product_id = l.product_id
                WHERE l.quantity IS NULL OR l.quantity < 1 OR dl.id IS NULL
                   OR l.quantity > dl.accepted - coalesce((SELECT sum(rl.quantity) FROM supplier_return_lines rl JOIN supplier_returns r ON r.id = rl.supplier_return_id
                                                           WHERE r.delivery_id = p_delivery_id AND rl.product_id = l.product_id), 0)) THEN
                PERFORM okn_fail('You cannot return more than was accepted and not returned yet.', 'items');
            END IF;
            INSERT INTO supplier_returns (id, delivery_id, returned_at, returned_by, resolution, reason)
            VALUES (p_id, p_delivery_id, now(), p_actor, p_resolution, left(btrim(p_reason), 255));
            INSERT INTO supplier_return_lines (supplier_return_id, product_id, quantity, unit_cost)
            SELECT p_id, l.product_id, l.quantity, l.unit_cost
            FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, quantity integer, unit_cost numeric)) WITH ORDINALITY AS l(product_id, quantity, unit_cost, n) ORDER BY n;
        END $$;

        CREATE OR REPLACE PROCEDURE supplier_return_replaced(p_actor bigint, p_id bigint)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            UPDATE supplier_returns SET replaced_at = now(), replaced_by = p_actor
            WHERE id = p_id AND resolution = 'replacement' AND replaced_at IS NULL;
            IF NOT FOUND THEN PERFORM okn_fail('This return is not waiting for a replacement.', 'return'); END IF;
        END $$;

        -- ===================================================================
        -- Sales
        -- ===================================================================

        -- A sale with its lines (released: handed over now; the rest is pending). A credit sale
        -- that uses the owner's credit-hold exception uses it up.
        CREATE OR REPLACE PROCEDURE sale_add(p_actor bigint, p_id bigint, p_payment_type text, p_customer_id bigint, p_lines jsonb,
            p_tendered numeric DEFAULT NULL, p_discount numeric DEFAULT 0, p_discount_reason text DEFAULT NULL,
            p_discount_approved_by bigint DEFAULT NULL, p_use_credit_exception boolean DEFAULT false)
        {{definer}} AS $$
        DECLARE
            v_subtotal numeric;
            v_total numeric;
            v_discount numeric := round(coalesce(p_discount, 0), 2);
        BEGIN
            PERFORM okn_actor(p_actor);
            IF p_payment_type NOT IN ('cash', 'credit') THEN PERFORM okn_fail('Choose cash or credit.', 'payment_type'); END IF;
            IF p_payment_type = 'credit' AND p_customer_id IS NULL THEN PERFORM okn_fail('A credit sale needs a trusted customer.', 'customer_id'); END IF;
            IF p_customer_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM customers WHERE id = p_customer_id) THEN
                PERFORM okn_fail('Choose a customer from the list.', 'customer_id');
            END IF;
            IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('Add at least one item.', 'items'); END IF;
            IF EXISTS (SELECT 1 FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, quantity integer, unit_price numeric, unit_cost numeric, released integer)
                       WHERE l.quantity IS NULL OR l.quantity < 1 OR l.released IS NULL OR l.released < 0 OR l.released > l.quantity
                          OR l.unit_price IS NULL OR l.unit_price < 0 OR l.unit_cost IS NULL OR l.unit_cost < 0
                          OR NOT EXISTS (SELECT 1 FROM products p WHERE p.id = l.product_id)) THEN
                PERFORM okn_fail('Every item needs a product, a quantity of at least 1 and its price.', 'items');
            END IF;

            SELECT round(sum(l.quantity * l.unit_price), 2) INTO v_subtotal
            FROM jsonb_to_recordset(p_lines) AS l(quantity integer, unit_price numeric);
            v_total := v_subtotal - v_discount;
            IF v_discount < 0 OR (v_discount > 0 AND v_discount >= v_subtotal) THEN
                PERFORM okn_fail(format('The discount must be less than the subtotal of %s.', okn_money(v_subtotal)), 'discount');
            END IF;
            IF v_discount > 0 AND okn_blank(p_discount_reason) IS NULL THEN PERFORM okn_fail('Give a reason for the discount.', 'discount_reason'); END IF;
            IF p_payment_type = 'cash' AND (p_tendered IS NULL OR p_tendered < v_total) THEN
                PERFORM okn_fail(format('The amount received is less than the total of %s.', okn_money(v_total)), 'tendered');
            END IF;

            IF p_use_credit_exception THEN
                UPDATE customers SET credit_exception_at = NULL, credit_exception_by = NULL, updated_at = now()
                WHERE id = p_customer_id AND credit_exception_at IS NOT NULL;
                IF NOT FOUND THEN PERFORM okn_fail('The owner has not allowed a credit sale for this customer.', 'customer_id'); END IF;
            END IF;

            INSERT INTO sales (id, sold_at, customer_id, payment_type, cashier_id, tendered, discount, discount_reason, discount_approved_by)
            VALUES (p_id, now(), p_customer_id, p_payment_type, p_actor,
                    CASE WHEN p_payment_type = 'cash' THEN round(p_tendered, 2) END, v_discount,
                    CASE WHEN v_discount > 0 THEN left(btrim(p_discount_reason), 120) END, CASE WHEN v_discount > 0 THEN p_discount_approved_by END);
            BEGIN
                INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, unit_cost, released)
                SELECT p_id, l.product_id, l.quantity, round(l.unit_price, 2), round(l.unit_cost, 2), l.released
                FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, quantity integer, unit_price numeric, unit_cost numeric, released integer)) WITH ORDINALITY AS l(product_id, quantity, unit_price, unit_cost, released, n)
                ORDER BY n;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('A product is on the sale twice: change its quantity instead.', 'items');
            END;
        END $$;

        -- Hands over pending items: never more than is pending on the line.
        CREATE OR REPLACE PROCEDURE sale_release(p_actor bigint, p_sale_id bigint, p_product_id bigint, p_quantity integer)
        {{definer}} AS $$
        DECLARE
            v_pending integer;
        BEGIN
            PERFORM okn_actor(p_actor);
            IF EXISTS (SELECT 1 FROM sales WHERE id = p_sale_id AND (cancel_approved IS TRUE OR (cancel_requested_at IS NOT NULL AND cancel_decided_at IS NULL))) THEN
                PERFORM okn_fail('This sale is cancelled or waiting on a cancellation.', 'release');
            END IF;
            SELECT quantity - released INTO v_pending FROM sale_items WHERE sale_id = p_sale_id AND product_id = p_product_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That product is not on this sale.', 'release'); END IF;
            IF p_quantity IS NULL OR p_quantity < 1 OR p_quantity > v_pending THEN
                PERFORM okn_fail(format('Only %s pending.', v_pending), format('release.%s', p_product_id));
            END IF;
            UPDATE sale_items SET released = released + p_quantity WHERE sale_id = p_sale_id AND product_id = p_product_id;
            INSERT INTO sale_releases (sale_id, product_id, quantity, released_at, released_by)
            VALUES (p_sale_id, p_product_id, p_quantity, now(), p_actor);
        END $$;

        CREATE OR REPLACE PROCEDURE sale_cancel_request(p_actor bigint, p_id bigint, p_reason text)
        {{definer}} AS $$
        DECLARE
            v_sale sales;
        BEGIN
            PERFORM okn_actor(p_actor);
            SELECT * INTO v_sale FROM sales WHERE id = p_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That sale does not exist.'); END IF;
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            IF v_sale.cancel_requested_at IS NOT NULL THEN
                PERFORM okn_fail(format('A cancellation of %s was already requested.', sale_number(p_id)), 'reason');
            END IF;
            IF EXISTS (SELECT 1 FROM sale_returns WHERE sale_id = p_id) THEN
                PERFORM okn_fail(format('Items of %s were already returned, so it cannot be cancelled.', sale_number(p_id)), 'reason');
            END IF;
            UPDATE sales SET cancel_requested_at = now(), cancel_requested_by = p_actor, cancel_reason = left(btrim(p_reason), 255) WHERE id = p_id;
        END $$;

        -- The owner approves or rejects (with a reason) a requested cancellation.
        CREATE OR REPLACE PROCEDURE sale_cancel_decide(p_actor bigint, p_id bigint, p_approved boolean, p_reason text DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            IF p_approved IS NULL THEN PERFORM okn_fail('Approve or reject the cancellation.'); END IF;
            IF NOT p_approved AND okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            UPDATE sales SET cancel_decided_at = now(), cancel_decided_by = p_actor, cancel_approved = p_approved,
                             cancel_decision_reason = CASE WHEN NOT p_approved THEN left(btrim(p_reason), 255) END
            WHERE id = p_id AND cancel_requested_at IS NOT NULL AND cancel_decided_at IS NULL;
            IF NOT FOUND THEN PERFORM okn_fail(format('%s has no cancellation waiting for approval.', sale_number(p_id)), 'reason'); END IF;
        END $$;

        -- A return or exchange: only released items, no more than were not returned yet.
        CREATE OR REPLACE PROCEDURE sale_return_add(p_actor bigint, p_id bigint, p_sale_id bigint, p_reason text, p_owner_approved boolean, p_items jsonb)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF NOT EXISTS (SELECT 1 FROM sales WHERE id = p_sale_id) THEN PERFORM okn_fail('That sale does not exist.'); END IF;
            IF EXISTS (SELECT 1 FROM sales WHERE id = p_sale_id AND cancel_approved IS TRUE) THEN
                PERFORM okn_fail(format('%s was cancelled. Nothing can be returned.', sale_number(p_sale_id)), 'items');
            END IF;
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            IF p_items IS NULL OR jsonb_array_length(p_items) = 0 THEN PERFORM okn_fail('Choose what is returned.', 'items'); END IF;
            IF EXISTS (
                SELECT 1 FROM jsonb_to_recordset(p_items) AS i(product_id bigint, quantity integer, condition text, resolution text)
                LEFT JOIN sale_items s ON s.sale_id = p_sale_id AND s.product_id = i.product_id
                WHERE s.id IS NULL OR i.quantity IS NULL OR i.quantity < 1
                   OR i.condition NOT IN ('sellable', 'damaged') OR i.resolution NOT IN ('refund', 'exchange')
                   OR i.quantity > s.released - coalesce((SELECT sum(ri.quantity) FROM sale_return_items ri JOIN sale_returns r ON r.id = ri.sale_return_id
                                                          WHERE r.sale_id = p_sale_id AND ri.product_id = i.product_id), 0)) THEN
                PERFORM okn_fail('You cannot return more than was handed over and not returned yet.', 'items');
            END IF;
            INSERT INTO sale_returns (id, sale_id, returned_at, processed_by, reason, owner_approved)
            VALUES (p_id, p_sale_id, now(), p_actor, left(btrim(p_reason), 255), coalesce(p_owner_approved, false));
            INSERT INTO sale_return_items (sale_return_id, product_id, quantity, condition, resolution)
            SELECT p_id, i.product_id, i.quantity, i.condition, i.resolution
            FROM ROWS FROM (jsonb_to_recordset(p_items) AS (product_id bigint, quantity integer, condition text, resolution text)) WITH ORDINALITY AS i(product_id, quantity, condition, resolution, n) ORDER BY n;
        END $$;

        -- ===================================================================
        -- Customers and billing
        -- ===================================================================

        CREATE OR REPLACE PROCEDURE customer_add(p_actor bigint, p_name text, p_contact_person text, p_phone text,
            p_address text, p_notes text, p_approved_by bigint, INOUT p_id bigint DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the customer''s name.', 'name'); END IF;
            IF okn_blank(p_phone) IS NULL THEN PERFORM okn_fail('Enter the phone number.', 'phone'); END IF;
            BEGIN
                INSERT INTO customers (name, contact_person, phone, address, notes, approved_on, approved_by, added_by, created_at, updated_at)
                VALUES (btrim(p_name), okn_blank(p_contact_person), btrim(p_phone), okn_blank(p_address), okn_blank(p_notes),
                        current_date, p_approved_by, p_actor, now(), now())
                RETURNING id INTO p_id;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('A customer with this name already exists.', 'name');
            END;
        END $$;

        CREATE OR REPLACE PROCEDURE customer_change(p_actor bigint, p_id bigint, p_name text, p_contact_person text, p_phone text,
            p_address text, p_notes text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the customer''s name.', 'name'); END IF;
            IF okn_blank(p_phone) IS NULL THEN PERFORM okn_fail('Enter the phone number.', 'phone'); END IF;
            BEGIN
                UPDATE customers SET name = btrim(p_name), contact_person = okn_blank(p_contact_person), phone = btrim(p_phone),
                                     address = okn_blank(p_address), notes = okn_blank(p_notes), updated_at = now()
                WHERE id = p_id;
                IF NOT FOUND THEN PERFORM okn_fail('That customer does not exist.'); END IF;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail('A customer with this name already exists.', 'name');
            END;
        END $$;

        CREATE OR REPLACE PROCEDURE customer_credit_exception_allow(p_actor bigint, p_id bigint)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            UPDATE customers SET credit_exception_at = now(), credit_exception_by = p_actor, updated_at = now() WHERE id = p_id;
            IF NOT FOUND THEN PERFORM okn_fail('That customer does not exist.'); END IF;
        END $$;

        CREATE OR REPLACE FUNCTION okn_check_payment(p_amount numeric, p_method text, p_reference_no text) RETURNS void
        LANGUAGE plpgsql IMMUTABLE AS $$
        BEGIN
            IF p_amount IS NULL OR p_amount <= 0 THEN PERFORM okn_fail('Enter an amount above zero.', 'amount'); END IF;
            IF p_method NOT IN ('cash', 'check') THEN PERFORM okn_fail('Choose cash or check.', 'method'); END IF;
            IF p_method = 'check' AND okn_blank(p_reference_no) IS NULL THEN PERFORM okn_fail('Enter the check number.', 'reference_no'); END IF;
        END $$;

        CREATE OR REPLACE PROCEDURE customer_payment_add(p_actor bigint, p_id bigint, p_customer_id bigint, p_paid_on date,
            p_amount numeric, p_method text, p_reference_no text, p_notes text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF NOT EXISTS (SELECT 1 FROM customers WHERE id = p_customer_id) THEN PERFORM okn_fail('Choose a customer.', 'customer_id'); END IF;
            PERFORM okn_check_payment(p_amount, p_method, p_reference_no);
            INSERT INTO customer_payments (id, customer_id, paid_on, amount, method, reference_no, notes, received_by, recorded_at)
            VALUES (p_id, p_customer_id, p_paid_on, round(p_amount, 2), p_method,
                    CASE WHEN p_method = 'check' THEN btrim(p_reference_no) END, left(okn_blank(p_notes), 500), p_actor, now());
        END $$;

        -- Corrects a payment entered wrongly; what it said before is kept in customer_payment_corrections.
        CREATE OR REPLACE PROCEDURE customer_payment_correct(p_actor bigint, p_id bigint, p_amount numeric, p_method text,
            p_reference_no text, p_reason text)
        {{definer}} AS $$
        DECLARE
            v_before customer_payments;
            v_reference text := CASE WHEN p_method = 'check' THEN btrim(p_reference_no) END;
        BEGIN
            PERFORM okn_actor(p_actor);
            SELECT * INTO v_before FROM customer_payments WHERE id = p_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That payment does not exist.'); END IF;
            IF v_before.status <> 'posted' THEN PERFORM okn_fail('A voided payment cannot be corrected.', 'amount'); END IF;
            PERFORM okn_check_payment(p_amount, p_method, p_reference_no);
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            IF round(p_amount, 2) = v_before.amount AND p_method = v_before.method AND v_reference IS NOT DISTINCT FROM v_before.reference_no THEN
                PERFORM okn_fail('Nothing was changed: enter what the payment should say.', 'amount');
            END IF;
            UPDATE customer_payments SET amount = round(p_amount, 2), method = p_method, reference_no = v_reference WHERE id = p_id;
            INSERT INTO customer_payment_corrections (customer_payment_id, old_amount, old_method, old_reference_no,
                                                      new_amount, new_method, new_reference_no, reason, corrected_by, corrected_at)
            VALUES (p_id, v_before.amount, v_before.method, v_before.reference_no, round(p_amount, 2), p_method, v_reference,
                    left(btrim(p_reason), 255), p_actor, now());
        END $$;

        CREATE OR REPLACE PROCEDURE customer_payment_void(p_actor bigint, p_id bigint, p_reason text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            UPDATE customer_payments SET status = 'voided', voided_at = now(), voided_by = p_actor, void_reason = left(btrim(p_reason), 255)
            WHERE id = p_id AND status = 'posted';
            IF NOT FOUND THEN PERFORM okn_fail('Only a posted payment can be voided.', 'reason'); END IF;
        END $$;

        -- Pays an advance back. Whether there is enough advance is the ledger's (Billing) check.
        CREATE OR REPLACE PROCEDURE customer_refund_add(p_actor bigint, p_customer_id bigint, p_amount numeric, p_method text,
            p_reference_no text, p_reason text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor);
            IF NOT EXISTS (SELECT 1 FROM customers WHERE id = p_customer_id) THEN PERFORM okn_fail('That customer does not exist.'); END IF;
            PERFORM okn_check_payment(p_amount, p_method, p_reference_no);
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            INSERT INTO customer_refunds (customer_id, refunded_on, amount, method, reference_no, reason, refunded_by, created_at)
            VALUES (p_customer_id, current_date, round(p_amount, 2), p_method, CASE WHEN p_method = 'check' THEN btrim(p_reference_no) END,
                    left(btrim(p_reason), 255), p_actor, now());
        END $$;

        -- The owner corrects an issued statement of account (BR-14).
        CREATE OR REPLACE PROCEDURE statement_correction_add(p_actor bigint, p_customer_id bigint, p_month text, p_number text,
            p_correction text, p_reason text)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            IF NOT EXISTS (SELECT 1 FROM customers WHERE id = p_customer_id) THEN PERFORM okn_fail('That customer does not exist.'); END IF;
            IF p_month IS NULL OR p_month !~ '^\d{4}-(0[1-9]|1[0-2])$' THEN PERFORM okn_fail('Choose the statement''s month.', 'month'); END IF;
            IF okn_blank(p_correction) IS NULL THEN PERFORM okn_fail('Say what is corrected.', 'correction'); END IF;
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            INSERT INTO statement_corrections (customer_id, month, statement_number, correction, reason, corrected_by, corrected_at)
            VALUES (p_customer_id, p_month, left(p_number, 30), left(btrim(p_correction), 500), left(btrim(p_reason), 255), p_actor, now());
        END $$;
        SQL;
};

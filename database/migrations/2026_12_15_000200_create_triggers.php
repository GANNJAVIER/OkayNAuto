<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Triggers that automate and guard the data (on top of the two read-only
 * triggers on audit_logs and stock_movements from phases 0 and 1).
 *
 * 1. Inventory: a stock movement fills in its unit cost, changes the product's
 *    stock (never below zero) and raises or resolves a low-stock alert.
 * 2. Validation: payment and delivery dates cannot be in the future; a voided
 *    payment and an approved cancellation are final.
 * 3. Monitoring: a change made directly in the database (pgAdmin, psql), not
 *    through the website, is written to the audit trail with what changed.
 *
 * The functions are SECURITY DEFINER (they run as the owner of the tables) so
 * they keep working once the website's own write privileges are revoked, with
 * a fixed search_path so nobody can slip in look-alike tables.
 */
return new class extends Migration
{
    /** Tables whose direct (outside the website) changes are audited. */
    public const MONITORED = [
        'products', 'users', 'role_permissions', 'settings', 'customers', 'sales', 'sale_items',
        'customer_payments', 'supplier_invoices', 'supplier_payments',
    ];

    public function up(): void
    {
        $definer = 'LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp';

        // 1. Inventory -------------------------------------------------------
        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION stock_movement_fill() RETURNS trigger $definer AS \$\$
            BEGIN
                -- The cost of these items: the product's cost now, unless the caller knows it (a delivery).
                IF NEW.unit_cost IS NULL THEN
                    SELECT cost INTO NEW.unit_cost FROM products WHERE id = NEW.product_id;
                END IF;
                NEW.at := COALESCE(NEW.at, now());
                RETURN NEW;
            END \$\$;

            CREATE OR REPLACE FUNCTION stock_movement_apply() RETURNS trigger $definer AS \$\$
            DECLARE
                v_stock integer;
                v_level integer;
            BEGIN
                SELECT stock INTO v_stock FROM products WHERE id = NEW.product_id FOR UPDATE;
                IF v_stock + NEW.quantity < 0 THEN
                    RAISE EXCEPTION 'Only % in stock: the stock cannot go below zero.', v_stock
                        USING ERRCODE = 'check_violation', TABLE = 'products';
                END IF;

                UPDATE products SET stock = stock + NEW.quantity, updated_at = now()
                    WHERE id = NEW.product_id RETURNING stock INTO v_stock;

                -- Low-stock level from Settings > Inventory (5 when not saved yet).
                SELECT (s.values ->> 'low_stock_default')::integer INTO v_level FROM settings s WHERE s.section = 'inventory';
                v_level := COALESCE(v_level, 5);

                IF v_stock <= v_level THEN
                    INSERT INTO stock_alerts (product_id, stock_movement_id, stock, low_stock_level)
                    VALUES (NEW.product_id, NEW.id, v_stock, v_level)
                    ON CONFLICT (product_id) WHERE resolved_at IS NULL DO NOTHING;
                ELSE
                    UPDATE stock_alerts SET resolved_at = now()
                    WHERE product_id = NEW.product_id AND resolved_at IS NULL;
                END IF;
                RETURN NULL;
            END \$\$;

            CREATE TRIGGER stock_movement_fill BEFORE INSERT ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION stock_movement_fill();
            CREATE TRIGGER stock_movement_apply AFTER INSERT ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION stock_movement_apply();
            SQL);

        // 2. Validation ------------------------------------------------------
        DB::unprepared(<<<SQL
            -- TG_ARGV[0]: the document prefix, e.g. OR (customer payments).
            CREATE OR REPLACE FUNCTION payment_guard() RETURNS trigger $definer AS \$\$
            BEGIN
                IF TG_OP = 'UPDATE' AND OLD.status = 'voided' THEN
                    RAISE EXCEPTION 'Payment %-% is voided and cannot be changed.', TG_ARGV[0], lpad(OLD.id::text, 4, '0')
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.paid_on > current_date THEN
                    RAISE EXCEPTION 'The payment date (%) cannot be in the future.', NEW.paid_on
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END \$\$;

            CREATE OR REPLACE FUNCTION sale_guard() RETURNS trigger $definer AS \$\$
            BEGIN
                IF TG_OP = 'UPDATE' AND OLD.cancel_approved IS TRUE THEN
                    RAISE EXCEPTION 'Sale SR-% is cancelled and cannot be changed.', lpad(OLD.id::text, 4, '0')
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.cancel_decided_at IS NOT NULL
                   AND NEW.cancel_approved IS DISTINCT FROM OLD.cancel_approved THEN
                    RAISE EXCEPTION 'The owner already decided on cancelling SR-%.', lpad(OLD.id::text, 4, '0')
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.sold_at > now() + interval '5 minutes' THEN
                    RAISE EXCEPTION 'A sale cannot be dated in the future (%).', NEW.sold_at
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END \$\$;

            CREATE OR REPLACE FUNCTION delivery_guard() RETURNS trigger $definer AS \$\$
            BEGIN
                IF NEW.received_at > now() + interval '5 minutes' THEN
                    RAISE EXCEPTION 'A delivery cannot be received in the future (%).', NEW.received_at
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END \$\$;

            CREATE TRIGGER customer_payment_guard BEFORE INSERT OR UPDATE ON customer_payments
                FOR EACH ROW EXECUTE FUNCTION payment_guard('OR');
            CREATE TRIGGER supplier_payment_guard BEFORE INSERT OR UPDATE ON supplier_payments
                FOR EACH ROW EXECUTE FUNCTION payment_guard('PAY');
            CREATE TRIGGER sale_guard BEFORE INSERT OR UPDATE ON sales
                FOR EACH ROW EXECUTE FUNCTION sale_guard();
            CREATE TRIGGER delivery_guard BEFORE INSERT OR UPDATE ON deliveries
                FOR EACH ROW EXECUTE FUNCTION delivery_guard();
            SQL);

        // 3. Monitoring ------------------------------------------------------
        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION audit_direct_change() RETURNS trigger $definer AS \$\$
            DECLARE
                v_old jsonb := CASE WHEN TG_OP <> 'INSERT' THEN to_jsonb(OLD) END;
                v_new jsonb := CASE WHEN TG_OP <> 'DELETE' THEN to_jsonb(NEW) END;
                v_row jsonb := COALESCE(v_new, v_old);
                v_changes jsonb := '[]';
                v_key text;
                v_app text := NULLIF(current_setting('application_name', true), '');
            BEGIN
                -- The website writes its own, fuller audit entries; seeders and the
                -- data generator mark their session as maintenance.
                IF session_user = 'okaynauto_web' OR current_setting('okaynauto.maintenance', true) = 'on' THEN
                    RETURN NULL;
                END IF;

                FOR v_key IN SELECT jsonb_object_keys(v_row) LOOP
                    CONTINUE WHEN v_key IN ('updated_at', 'password', 'remember_token');
                    IF (v_old -> v_key) IS DISTINCT FROM (v_new -> v_key) THEN
                        v_changes := v_changes || jsonb_build_array(jsonb_build_object(
                            'field', v_key, 'old', v_old ->> v_key, 'new', v_new ->> v_key));
                    END IF;
                END LOOP;
                IF TG_OP = 'UPDATE' AND jsonb_array_length(v_changes) = 0 THEN
                    RETURN NULL;
                END IF;

                INSERT INTO audit_logs (at, user_id, module, event, action, reference, description, changes, ip, device)
                VALUES (
                    now(), NULL, 'Database', 'security',
                    CASE TG_OP WHEN 'INSERT' THEN 'Added' WHEN 'UPDATE' THEN 'Changed' ELSE 'Deleted' END
                        || ' ' || TG_TABLE_NAME || ' directly in the database',
                    left(TG_TABLE_NAME || ' ' || COALESCE('#' || (v_row ->> 'id'), v_row ->> 'section',
                        (v_row ->> 'role') || '/' || (v_row ->> 'permission'), ''), 80),
                    format('%s on %s by database login %s%s, not through the website.', TG_OP, TG_TABLE_NAME, session_user,
                        COALESCE(' (' || v_app || ')', '')),
                    v_changes,
                    host(inet_client_addr()),
                    left(COALESCE(v_app, 'Database client'), 80)
                );
                RETURN NULL;
            END \$\$;
            SQL);
        foreach (self::MONITORED as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_audit_direct AFTER INSERT OR UPDATE OR DELETE ON $table
                FOR EACH ROW EXECUTE FUNCTION audit_direct_change()");
        }

        // Trigger functions are fired by PostgreSQL, never called directly.
        DB::statement('REVOKE EXECUTE ON FUNCTION stock_movement_fill(), stock_movement_apply(), payment_guard(), sale_guard(),
            delivery_guard(), audit_direct_change() FROM PUBLIC');
    }

    public function down(): void
    {
        foreach (self::MONITORED as $table) {
            DB::statement("DROP TRIGGER IF EXISTS {$table}_audit_direct ON $table");
        }
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS stock_movement_fill ON stock_movements;
            DROP TRIGGER IF EXISTS stock_movement_apply ON stock_movements;
            DROP TRIGGER IF EXISTS customer_payment_guard ON customer_payments;
            DROP TRIGGER IF EXISTS supplier_payment_guard ON supplier_payments;
            DROP TRIGGER IF EXISTS sale_guard ON sales;
            DROP TRIGGER IF EXISTS delivery_guard ON deliveries;
            DROP FUNCTION IF EXISTS stock_movement_fill(), stock_movement_apply(), payment_guard(), sale_guard(),
                delivery_guard(), audit_direct_change();
            SQL);
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Each sale's totals kept on the sale: item_count, subtotal (lines at the
 * receipt prices, before the discount) and cost (lines at the stored unit
 * costs). The trigger sale_items_totals keeps them equal to the sale's lines,
 * so totals over a million sales read only the sales table instead of adding
 * up 1.6 million lines on every page (Sales History totals row, dashboard,
 * reports).
 *
 * Also: sale_guard lets these columns be updated on a cancelled sale (only the
 * trigger writes them), and the guards' messages show ids of any length
 * (SR-1000001; lpad(id, 4) cut them to four digits). down() keeps those
 * guards and sale_number(), which they use.
 */
return new class extends Migration
{
    public function up(): void
    {
        $definer = 'LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp';

        DB::unprepared(<<<SQL
            ALTER TABLE sales
                ADD COLUMN item_count integer NOT NULL DEFAULT 0,
                ADD COLUMN subtotal numeric(12, 2) NOT NULL DEFAULT 0,
                ADD COLUMN cost numeric(12, 2) NOT NULL DEFAULT 0;

            -- SR-0168, SR-1000001: at least four digits, never cut (DocumentNumber::make()).
            CREATE OR REPLACE FUNCTION sale_number(p_id bigint) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE AS \$\$
                SELECT 'SR-' || lpad(p_id::text, greatest(4, length(p_id::text)), '0')
            \$\$;
            REVOKE EXECUTE ON FUNCTION sale_number(bigint) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION sale_number(bigint) TO okn_app, okn_readonly;

            -- Recounted from the lines, so the totals can never drift from them.
            CREATE OR REPLACE FUNCTION sale_items_totals() RETURNS trigger $definer AS \$\$
            DECLARE
                v_sale bigint;
            BEGIN
                FOREACH v_sale IN ARRAY ARRAY[CASE WHEN TG_OP <> 'INSERT' THEN OLD.sale_id END,
                                              CASE WHEN TG_OP <> 'DELETE' THEN NEW.sale_id END] LOOP
                    CONTINUE WHEN v_sale IS NULL;
                    UPDATE sales s SET (item_count, subtotal, cost) = (
                        SELECT coalesce(sum(i.quantity), 0), coalesce(sum(i.quantity * i.unit_price), 0), coalesce(sum(i.quantity * i.unit_cost), 0)
                        FROM sale_items i WHERE i.sale_id = v_sale)
                    WHERE s.id = v_sale;
                    EXIT WHEN TG_OP = 'UPDATE' AND OLD.sale_id = NEW.sale_id;
                END LOOP;
                RETURN NULL;
            END \$\$;
            REVOKE EXECUTE ON FUNCTION sale_items_totals() FROM PUBLIC;

            CREATE TRIGGER sale_items_totals AFTER INSERT OR DELETE OR UPDATE OF sale_id, quantity, unit_price, unit_cost ON sale_items
                FOR EACH ROW EXECUTE FUNCTION sale_items_totals();

            CREATE OR REPLACE FUNCTION sale_guard() RETURNS trigger $definer AS \$\$
            BEGIN
                -- Only the totals changed (trigger sale_items_totals): always allowed.
                IF TG_OP = 'UPDATE' AND (NEW.item_count, NEW.subtotal, NEW.cost) IS DISTINCT FROM (OLD.item_count, OLD.subtotal, OLD.cost)
                   AND to_jsonb(NEW) - '{item_count,subtotal,cost}'::text[] = to_jsonb(OLD) - '{item_count,subtotal,cost}'::text[] THEN
                    RETURN NEW;
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.cancel_approved IS TRUE THEN
                    RAISE EXCEPTION 'Sale % is cancelled and cannot be changed.', sale_number(OLD.id)
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.cancel_decided_at IS NOT NULL
                   AND NEW.cancel_approved IS DISTINCT FROM OLD.cancel_approved THEN
                    RAISE EXCEPTION 'The owner already decided on cancelling %.', sale_number(OLD.id)
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.sold_at > now() + interval '5 minutes' THEN
                    RAISE EXCEPTION 'A sale cannot be dated in the future (%).', NEW.sold_at
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END \$\$;

            CREATE OR REPLACE FUNCTION payment_guard() RETURNS trigger $definer AS \$\$
            BEGIN
                IF TG_OP = 'UPDATE' AND OLD.status = 'voided' THEN
                    RAISE EXCEPTION 'Payment %-% is voided and cannot be changed.', TG_ARGV[0], lpad(OLD.id::text, greatest(4, length(OLD.id::text)), '0')
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.paid_on > current_date THEN
                    RAISE EXCEPTION 'The payment date (%) cannot be in the future.', NEW.paid_on
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END \$\$;
            SQL);

        // Fill them in for the sales already stored (the owner's bulk update: triggers off meanwhile).
        DB::unprepared(<<<'SQL'
            ALTER TABLE sales DISABLE TRIGGER USER;
            UPDATE sales s SET item_count = t.item_count, subtotal = t.subtotal, cost = t.cost
            FROM (SELECT sale_id, sum(quantity) AS item_count, sum(quantity * unit_price) AS subtotal, sum(quantity * unit_cost) AS cost
                  FROM sale_items GROUP BY sale_id) t
            WHERE t.sale_id = s.id;
            ALTER TABLE sales ENABLE TRIGGER USER;
            ANALYZE sales;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS sale_items_totals ON sale_items;
            DROP FUNCTION IF EXISTS sale_items_totals();
            ALTER TABLE sales DROP COLUMN IF EXISTS item_count, DROP COLUMN IF EXISTS subtotal, DROP COLUMN IF EXISTS cost;
            SQL);
    }
};

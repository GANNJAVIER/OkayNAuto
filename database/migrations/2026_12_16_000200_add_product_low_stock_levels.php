<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * FR-INV-10: every product has its own low-stock level, set by the owner on
 * the product form. A product is "low stock" when its quantity on hand is at
 * or below that level (out of stock at 0). New products start at the default
 * in Settings > Inventory, which is the level every existing product gets now.
 *
 * product_add and product_change take the level (p_low_stock_level), and the
 * stock_movement_apply trigger raises and clears stock_alerts against the
 * product's own level instead of the one shop-wide setting.
 */
return new class extends Migration
{
    private const DEFINER = 'LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp';

    public function up(): void
    {
        $default = (int) (DB::scalar("SELECT (values ->> 'low_stock_default')::integer FROM settings WHERE section = 'inventory'") ?? 5);

        DB::statement('ALTER TABLE products ADD COLUMN low_stock_level integer NOT NULL DEFAULT 5');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_low_stock_level_check CHECK (low_stock_level BETWEEN 0 AND 100000)');
        DB::statement("COMMENT ON COLUMN products.low_stock_level IS 'Low stock at or below this quantity on hand (FR-INV-10); set by the owner.'");

        // Existing products take the shop-wide level they were judged by until now.
        // A direct UPDATE is logged by products_audit_direct unless maintenance is on.
        DB::transaction(function () use ($default) {
            DB::statement("SELECT set_config('okaynauto.maintenance', 'on', true)");
            DB::update('UPDATE products SET low_stock_level = ?', [$default]);
        });

        DB::unprepared('DROP PROCEDURE IF EXISTS product_add(bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, bigint)');
        DB::unprepared('DROP PROCEDURE IF EXISTS product_change(bigint, bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, text, text)');

        DB::unprepared(str_replace('{{definer}}', self::DEFINER, <<<'SQL'
            CREATE OR REPLACE PROCEDURE product_add(p_actor bigint, p_sku text, p_name text, p_category_id bigint, p_brand text,
                p_unit text, p_cost numeric, p_markup integer, p_price numeric, p_conversions jsonb, p_low_stock_level integer,
                INOUT p_id bigint DEFAULT NULL)
            {{definer}} AS $$
            BEGIN
                PERFORM okn_actor(p_actor, 'owner');
                PERFORM okn_check_product(p_sku, p_name, p_category_id, p_unit, p_cost, p_markup, p_price, p_conversions);
                IF p_low_stock_level IS NULL OR p_low_stock_level < 0 OR p_low_stock_level > 100000 THEN
                    PERFORM okn_fail('The low-stock level must be from 0 to 100,000.', 'low_stock_level');
                END IF;
                BEGIN
                    INSERT INTO products (sku, name, category_id, brand, unit, cost, markup, stock, low_stock_level,
                                          created_by, updated_by, created_at, updated_at)
                    VALUES (btrim(p_sku), btrim(p_name), p_category_id, okn_blank(p_brand), btrim(p_unit), round(p_cost, 2), p_markup, 0,
                            p_low_stock_level, p_actor, p_actor, now(), now())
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
                p_low_stock_level integer, p_price_change text DEFAULT NULL, p_price_note text DEFAULT NULL)
            {{definer}} AS $$
            DECLARE
                v_stock integer;
            BEGIN
                PERFORM okn_actor(p_actor, 'owner');
                SELECT stock INTO v_stock FROM products WHERE id = p_id FOR UPDATE;
                IF NOT FOUND THEN PERFORM okn_fail('That product does not exist.'); END IF;
                PERFORM okn_check_product(p_sku, p_name, p_category_id, p_unit, p_cost, p_markup, p_price, p_conversions);
                IF p_low_stock_level IS NULL OR p_low_stock_level < 0 OR p_low_stock_level > 100000 THEN
                    PERFORM okn_fail('The low-stock level must be from 0 to 100,000.', 'low_stock_level');
                END IF;
                BEGIN
                    UPDATE products SET sku = btrim(p_sku), name = btrim(p_name), category_id = p_category_id, brand = okn_blank(p_brand),
                                        unit = btrim(p_unit), cost = round(p_cost, 2), markup = p_markup,
                                        low_stock_level = p_low_stock_level, updated_by = p_actor, updated_at = now()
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

                -- A new level can make the product low (or no longer low) without any stock moving.
                IF v_stock <= p_low_stock_level THEN
                    INSERT INTO stock_alerts (product_id, stock_movement_id, stock, low_stock_level, raised_at)
                    VALUES (p_id, NULL, v_stock, p_low_stock_level, now())
                    ON CONFLICT (product_id) WHERE resolved_at IS NULL DO NOTHING;
                ELSE
                    UPDATE stock_alerts SET resolved_at = now() WHERE product_id = p_id AND resolved_at IS NULL;
                END IF;
            END $$;

            CREATE OR REPLACE FUNCTION stock_movement_apply() RETURNS trigger {{definer}} AS $$
            DECLARE
                v_stock integer;
                v_level integer;
            BEGIN
                SELECT stock INTO v_stock FROM products WHERE id = NEW.product_id FOR UPDATE;
                IF v_stock + NEW.quantity < 0 THEN
                    RAISE EXCEPTION 'Only % in stock: the stock cannot go below zero.', v_stock
                        USING ERRCODE = 'check_violation', TABLE = 'products';
                END IF;

                -- The product's own low-stock level (FR-INV-10).
                UPDATE products SET stock = stock + NEW.quantity, updated_at = now()
                    WHERE id = NEW.product_id RETURNING stock, low_stock_level INTO v_stock, v_level;

                IF v_stock <= v_level THEN
                    INSERT INTO stock_alerts (product_id, stock_movement_id, stock, low_stock_level)
                    VALUES (NEW.product_id, NEW.id, v_stock, v_level)
                    ON CONFLICT (product_id) WHERE resolved_at IS NULL DO NOTHING;
                ELSE
                    UPDATE stock_alerts SET resolved_at = now()
                    WHERE product_id = NEW.product_id AND resolved_at IS NULL;
                END IF;
                RETURN NULL;
            END $$;
            SQL));

        foreach ([
            'product_add(bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, integer, bigint)',
            'product_change(bigint, bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, integer, text, text)',
        ] as $signature) {
            DB::statement("REVOKE EXECUTE ON ROUTINE $signature FROM PUBLIC");
            DB::statement("GRANT EXECUTE ON ROUTINE $signature TO okn_owner");
        }
    }

    public function down(): void
    {
        // Rebuilding the earlier procedures and trigger: run the 000200 and 000500 migrations again.
        DB::unprepared('DROP PROCEDURE IF EXISTS product_add(bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, integer, bigint)');
        DB::unprepared('DROP PROCEDURE IF EXISTS product_change(bigint, bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, integer, text, text)');
        DB::statement('ALTER TABLE products DROP COLUMN IF EXISTS low_stock_level');
    }
};

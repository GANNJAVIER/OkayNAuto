<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client request (Dec 2026): the owner lists the suppliers of a product on the
 * product form, and a supplier's page lists its products with no cost. A
 * product has many suppliers; the owner compares their costs (the product
 * page's Supplier costs, from deliveries) and orders from the cheapest, so
 * typing a cost for every supplier would be double work.
 *
 * supplier_product_link() puts a product on a supplier's list (or back on it)
 * without a cost; a quote already saved is kept. supplier_product_quote() and
 * supplier_product_remove() stay as they are.
 */
return new class extends Migration
{
    private const DEFINER = 'LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp';

    public function up(): void
    {
        DB::unprepared(str_replace('{{definer}}', self::DEFINER, <<<'SQL'
            CREATE OR REPLACE PROCEDURE supplier_product_link(p_actor bigint, p_supplier_id bigint, p_product_id bigint)
            {{definer}} AS $$
            BEGIN
                PERFORM okn_actor(p_actor);
                IF NOT EXISTS (SELECT 1 FROM suppliers WHERE id = p_supplier_id) THEN PERFORM okn_fail('Choose a supplier.', 'suppliers'); END IF;
                IF NOT EXISTS (SELECT 1 FROM products WHERE id = p_product_id) THEN PERFORM okn_fail('Choose a product.', 'product_id'); END IF;
                INSERT INTO supplier_products (supplier_id, product_id, removed_at, updated_by, updated_at)
                VALUES (p_supplier_id, p_product_id, NULL, p_actor, now())
                ON CONFLICT (supplier_id, product_id) DO UPDATE SET removed_at = NULL,
                    updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
            END $$;
        SQL));

        DB::statement('REVOKE ALL ON ROUTINE supplier_product_link(bigint, bigint, bigint) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON ROUTINE supplier_product_link(bigint, bigint, bigint) TO okn_owner, okn_cashier, okn_inventory_billing');
        DB::statement("COMMENT ON TABLE supplier_products IS 'What each supplier sells: listed with no cost (supplier_product_link), with a quote, or taken off the list (removed_at). Delivered costs come from deliveries.'");
    }

    public function down(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS supplier_product_link(bigint, bigint, bigint)');
    }
};

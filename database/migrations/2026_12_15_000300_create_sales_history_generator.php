<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The sales history generator (Database Administration rubric: at least
 * 1,000,000 records made with generate_series()).
 *
 * generate_sales_history() fills `sales` with p_total receipts from p_from up
 * to now, with their `sale_items`, the customer payments that settled the
 * credit sales, and the stock movements of the receipts inside the stock
 * ledger (since p_ledger_from). Everything refers to existing rows: the five
 * trusted customers, the cashiers and owner, the ten products.
 *
 * Realistic shape: only during store hours (Monday to Saturday 7 AM to 3 PM,
 * Sunday 7 AM to 12 NN), busiest at midday; Saturdays busy,
 * Sundays half; closed on New Year's Day and Christmas; December and the rainy
 * season busier; about 15% growth over the period. Costs and prices were up
 * to 12% lower at the start (price = cost + markup, rounded to ₱5, the app's
 * rule). Most receipts are cash; about 2% are credit sales of the trusted
 * customers, all before p_credit_until and all paid the next month, so today's
 * balances are untouched. Products' stock now is untouched too: generated
 * December sales are history inside the ledger, like the seeded ones.
 *
 * Generated rows use ids from 1,000,001 (SR-1000001, OR-1000001), so the
 * app's own numbering (SR-0168 next) never meets them, and
 * remove_sales_history() can take them out again. Only the owner of the tables
 * may run either procedure.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE PROCEDURE generate_sales_history(
                p_total integer DEFAULT 1000000,
                p_from date DEFAULT DATE '2024-01-01',
                p_until timestamp DEFAULT localtimestamp,
                p_credit_until date DEFAULT DATE '2026-07-01',
                p_ledger_from date DEFAULT DATE '2026-12-01',
                p_seed double precision DEFAULT 0.42
            )
            LANGUAGE plpgsql SET search_path = public, pg_temp AS $$
            DECLARE
                c_first constant bigint := 1000001;
                v_until timestamp := least(p_until, localtimestamp - interval '5 minutes');
                v_span integer;
                v_customers bigint[];
                v_cashiers bigint[];
                v_billing bigint[];
            BEGIN
                IF p_total < 1 OR p_from > v_until::date THEN
                    RAISE EXCEPTION 'Nothing to generate: % receipts from % to %.', p_total, p_from, v_until;
                END IF;
                IF EXISTS (SELECT 1 FROM sales WHERE id >= c_first) THEN
                    RAISE EXCEPTION 'The sales history is already there (SR-1000001 exists). Run CALL remove_sales_history() first.';
                END IF;

                SELECT array_agg(id ORDER BY id) INTO v_customers FROM customers;
                -- Cashiers ring up most sales; the owner covers the counter now and then.
                SELECT array_agg(id ORDER BY id) INTO v_cashiers FROM users WHERE role = 'cashier';
                v_cashiers := v_cashiers || v_cashiers || v_cashiers || (SELECT array_agg(id) FROM users WHERE role = 'owner');
                SELECT array_agg(id ORDER BY id) INTO v_billing FROM users WHERE role IN ('owner', 'inventory_billing');
                IF v_customers IS NULL OR v_cashiers IS NULL OR NOT EXISTS (SELECT 1 FROM products) THEN
                    RAISE EXCEPTION 'Seed the customers, users and products first.';
                END IF;

                PERFORM setseed(p_seed);
                v_span := greatest(1, v_until::date - p_from);

                -- 1. How many receipts each day ------------------------------------
                CREATE TEMP TABLE gen_days ON COMMIT DROP AS
                SELECT d::date AS day,
                       CASE WHEN to_char(d, 'MM-DD') IN ('01-01', '12-25') THEN 0 ELSE 1 END
                       * CASE extract(isodow FROM d) WHEN 6 THEN 1.35 WHEN 7 THEN 0.55 ELSE 1.0 END
                       * CASE extract(month FROM d) WHEN 12 THEN 1.25 WHEN 1 THEN 0.90 WHEN 6 THEN 1.10
                                                    WHEN 7 THEN 1.15 WHEN 8 THEN 1.15 WHEN 9 THEN 1.10 ELSE 1.0 END
                       * (1 + 0.15 * (d::date - p_from) / v_span)
                       -- Today only counts the hours already open.
                       * CASE WHEN d::date = v_until::date
                              THEN least(1, greatest(0, extract(epoch FROM v_until - (d::date + time '07:00'))
                                                             / CASE extract(isodow FROM d) WHEN 7 THEN 18000 ELSE 28800 END))
                              ELSE 1 END AS weight
                FROM generate_series(p_from, v_until::date, interval '1 day') AS d;

                CREATE TEMP TABLE gen_counts ON COMMIT DROP AS
                SELECT day, floor(share)::integer AS n, share - floor(share) AS rest
                FROM (SELECT day, p_total * weight / sum(weight) OVER () AS share FROM gen_days) s;
                -- Hand out the rounding leftovers so the total is exact.
                UPDATE gen_counts g SET n = n + 1
                FROM (SELECT day FROM gen_counts ORDER BY rest DESC, day
                      LIMIT (SELECT p_total - sum(n) FROM gen_counts)) x
                WHERE g.day = x.day;

                -- 2. The receipts, numbered in time order ---------------------------
                CREATE TEMP TABLE gen_sales ON COMMIT DROP AS
                SELECT c_first - 1 + row_number() OVER (ORDER BY ts, r) AS id, ts, r, r_disc, r_tender, r_lines,
                       CASE WHEN r < 0.02 AND ts < p_credit_until THEN 'credit' ELSE 'cash' END AS payment_type,
                       v_customers[1 + floor(r_customer * array_length(v_customers, 1))::integer] AS customer,
                       v_cashiers[1 + floor(r_cashier * array_length(v_cashiers, 1))::integer] AS cashier,
                       (ts::date - p_from)::numeric / v_span AS age
                FROM (
                    -- Store hours: 7 AM to 3 PM (8 h), Sundays 7 AM to 12 NN (5 h).
                    SELECT c.day + make_interval(secs => (7 * 3600 + (least(open_secs, day_secs) - 1) * (random() + random()) / 2)::integer) AS ts,
                           random() AS r, random() AS r_customer, random() AS r_cashier, random() AS r_disc, random() AS r_tender,
                           random() AS r_lines
                    FROM (SELECT day, n, day_secs, CASE WHEN day = v_until::date
                                              THEN greatest(60, extract(epoch FROM v_until - (day + time '07:00')))
                                              ELSE day_secs END AS open_secs
                          FROM (SELECT day, n, CASE extract(isodow FROM day) WHEN 7 THEN 18000 ELSE 28800 END AS day_secs
                                FROM gen_counts WHERE n > 0) g) c
                    CROSS JOIN LATERAL generate_series(1, c.n)
                ) x;

                -- 3. Their lines: 1 to 3 different products, cheaper items more often.
                CREATE TEMP TABLE gen_products ON COMMIT DROP AS
                SELECT id, cost, markup, 1000 / sqrt(cost) AS weight FROM products;

                CREATE TEMP TABLE gen_items ON COMMIT DROP AS
                SELECT s.id AS sale_id, p.id AS product_id,
                       1 + floor(random() ^ 2 * CASE WHEN p.cost < 400 THEN 6 ELSE 2 END)::integer AS quantity,
                       round(p.cost * (0.88 + 0.12 * s.age), 2) AS unit_cost, p.markup
                FROM gen_sales s
                CROSS JOIN LATERAL (
                    SELECT gp.id, gp.cost, gp.markup FROM gen_products gp
                    ORDER BY -ln(1 - random()) / gp.weight     -- weighted pick without repeats
                    LIMIT 1 + (s.r_lines < 0.45)::integer + (s.r_lines < 0.15)::integer   -- 1.6 lines on average
                ) p;
                ALTER TABLE gen_items ADD COLUMN unit_price numeric(12, 2);
                UPDATE gen_items SET unit_price = round(round(unit_cost * (100 + markup) / 100, 2) / 5) * 5;

                CREATE TEMP TABLE gen_totals ON COMMIT DROP AS
                SELECT sale_id, sum(quantity) AS item_count, sum(quantity * unit_price) AS subtotal, sum(quantity * unit_cost) AS cost FROM gen_items GROUP BY sale_id;
                ALTER TABLE gen_totals ADD PRIMARY KEY (sale_id);
                ALTER TABLE gen_sales ADD PRIMARY KEY (id);

                -- 4. Save them (the owner's bulk load: per-row triggers off meanwhile) --
                ALTER TABLE sales DISABLE TRIGGER USER;
                ALTER TABLE sale_items DISABLE TRIGGER USER;
                ALTER TABLE customer_payments DISABLE TRIGGER USER;
                ALTER TABLE stock_movements DISABLE TRIGGER stock_movement_apply;

                INSERT INTO sales (id, sold_at, customer_id, payment_type, cashier_id, tendered, discount, discount_reason, discount_approved_by,
                                   item_count, subtotal, cost)
                SELECT s.id, s.ts,
                       CASE WHEN s.payment_type = 'credit' THEN s.customer END,
                       s.payment_type, s.cashier,
                       CASE WHEN s.payment_type = 'credit' THEN NULL
                            WHEN s.r_tender < 0.35 THEN t.subtotal - t.discount
                            WHEN s.r_tender < 0.85 THEN ceil((t.subtotal - t.discount) / 100) * 100
                            ELSE ceil((t.subtotal - t.discount) / 500) * 500 + 500 END,
                       t.discount,
                       CASE WHEN t.discount > 0 THEN (ARRAY['Suki discount', 'Bulk purchase', 'Price match with nearby store'])[1 + floor(s.r_disc * 100)::integer % 3] END,
                       CASE WHEN t.discount > 0 THEN v_billing[1] END,
                       t.item_count, t.subtotal, t.cost
                FROM gen_sales s
                JOIN (SELECT g.sale_id, g.item_count, g.subtotal, g.cost, CASE WHEN gs.payment_type = 'cash' AND gs.r_disc < 0.03 THEN round(g.subtotal * 0.05) ELSE 0 END AS discount
                      FROM gen_totals g JOIN gen_sales gs ON gs.id = g.sale_id) t ON t.sale_id = s.id
                ORDER BY s.id;

                INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, unit_cost, released)
                SELECT sale_id, product_id, quantity, unit_price, unit_cost, quantity FROM gen_items ORDER BY sale_id, product_id;

                -- Each customer's credit sales of a month, paid 5 to 25 days after the month ends.
                INSERT INTO customer_payments (id, customer_id, paid_on, amount, method, reference_no, notes, received_by, recorded_at)
                SELECT c_first - 1 + row_number() OVER (ORDER BY paid_on, customer_id), customer_id, paid_on, amount,
                       CASE WHEN r < 0.6 THEN 'check' ELSE 'cash' END,
                       CASE WHEN r < 0.6 THEN (ARRAY['BPI', 'BDO', 'Metrobank', 'Landbank'])[1 + floor(r * 100)::integer % 4]
                                              || ' ' || lpad((floor(r * 9999999))::integer::text, 7, '0') END,
                       'Payment for ' || to_char(month, 'FMMonth YYYY'),
                       v_billing[1 + floor(r * array_length(v_billing, 1))::integer], paid_on + time '07:30'
                           + make_interval(mins => floor(r * CASE extract(isodow FROM paid_on) WHEN 7 THEN 270 ELSE 450 END)::integer)
                FROM (
                    SELECT customer_id, month, amount, r,
                           least((month + interval '1 month' + make_interval(days => 4 + floor(r * 21)::integer))::date, v_until::date) AS paid_on
                    FROM (
                        SELECT s.customer AS customer_id, date_trunc('month', s.ts)::date AS month, sum(t.subtotal) AS amount, random() AS r
                        FROM gen_sales s JOIN gen_totals t ON t.sale_id = s.id
                        WHERE s.payment_type = 'credit'
                        GROUP BY s.customer, date_trunc('month', s.ts)
                    ) m
                ) p;

                -- Receipts inside the stock ledger get their stock movements (history: stock now is already counted).
                INSERT INTO stock_movements (product_id, at, type, source, reference, quantity, unit_cost, user_id)
                SELECT i.product_id, s.ts, 'stock_out', 'Sale', 'SR-' || s.id, -i.quantity, i.unit_cost, s.cashier
                FROM gen_items i JOIN gen_sales s ON s.id = i.sale_id
                WHERE s.ts >= p_ledger_from
                ORDER BY s.ts, i.sale_id, i.product_id;

                ALTER TABLE sales ENABLE TRIGGER USER;
                ALTER TABLE sale_items ENABLE TRIGGER USER;
                ALTER TABLE customer_payments ENABLE TRIGGER USER;
                ALTER TABLE stock_movements ENABLE TRIGGER stock_movement_apply;

                ANALYZE sales;
                ANALYZE sale_items;
                ANALYZE customer_payments;
                ANALYZE stock_movements;

                RAISE NOTICE 'Generated % receipts (% lines) from % to %.', p_total, (SELECT count(*) FROM gen_items), p_from, v_until;
            END $$;

            CREATE OR REPLACE PROCEDURE remove_sales_history()
            LANGUAGE plpgsql SET search_path = public, pg_temp AS $$
            BEGIN
                ALTER TABLE stock_movements DISABLE TRIGGER USER;
                ALTER TABLE sales DISABLE TRIGGER USER;
                ALTER TABLE sale_items DISABLE TRIGGER USER;
                ALTER TABLE customer_payments DISABLE TRIGGER USER;

                DELETE FROM stock_movements WHERE source = 'Sale' AND reference ~ '^SR-[0-9]{7}$';
                DELETE FROM sale_items WHERE sale_id >= 1000001;
                DELETE FROM sales WHERE id >= 1000001;
                DELETE FROM customer_payments WHERE id >= 1000001;

                ALTER TABLE stock_movements ENABLE TRIGGER USER;
                ALTER TABLE sales ENABLE TRIGGER USER;
                ALTER TABLE sale_items ENABLE TRIGGER USER;
                ALTER TABLE customer_payments ENABLE TRIGGER USER;
            END $$;

            REVOKE EXECUTE ON PROCEDURE generate_sales_history(integer, date, timestamp, date, date, double precision) FROM PUBLIC;
            REVOKE EXECUTE ON PROCEDURE remove_sales_history() FROM PUBLIC;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP PROCEDURE IF EXISTS generate_sales_history(integer, date, timestamp, date, date, double precision);
            DROP PROCEDURE IF EXISTS remove_sales_history();
            SQL);
    }
};

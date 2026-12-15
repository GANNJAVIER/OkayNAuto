<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client request (Dec 2026): a customer payment or advance refund by check
 * needs the check number, and one in cash has none (the form locks the box).
 * The database already refused a check without a number; this adds the other
 * half, in okn_check_payment() (a clear message for the form) and in the
 * tables' CHECK constraints (nothing can slip past the procedures).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION okn_check_payment(p_amount numeric, p_method text, p_reference_no text) RETURNS void
            LANGUAGE plpgsql IMMUTABLE AS $$
            BEGIN
                IF p_amount IS NULL OR p_amount <= 0 THEN PERFORM okn_fail('Enter an amount above zero.', 'amount'); END IF;
                IF p_method NOT IN ('cash', 'check') THEN PERFORM okn_fail('Choose cash or check.', 'method'); END IF;
                IF p_method = 'check' AND okn_blank(p_reference_no) IS NULL THEN PERFORM okn_fail('Enter the check number.', 'reference_no'); END IF;
                IF p_method = 'cash' AND okn_blank(p_reference_no) IS NOT NULL THEN
                    PERFORM okn_fail('A cash payment has no check number. Clear it, or choose Check.', 'reference_no');
                END IF;
            END $$;

            UPDATE customer_payments SET reference_no = NULL WHERE method = 'cash' AND reference_no IS NOT NULL AND btrim(reference_no) = '';
            UPDATE customer_refunds SET reference_no = NULL WHERE method = 'cash' AND reference_no IS NOT NULL AND btrim(reference_no) = '';

            ALTER TABLE customer_payments DROP CONSTRAINT customer_payments_values;
            ALTER TABLE customer_payments ADD CONSTRAINT customer_payments_values CHECK (amount > 0 AND (
                (method = 'cash' AND reference_no IS NULL) OR (method = 'check' AND reference_no IS NOT NULL)));

            ALTER TABLE customer_refunds DROP CONSTRAINT customer_refunds_values;
            ALTER TABLE customer_refunds ADD CONSTRAINT customer_refunds_values CHECK (amount > 0 AND (
                (method = 'cash' AND reference_no IS NULL) OR (method = 'check' AND reference_no IS NOT NULL)));
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE customer_payments DROP CONSTRAINT customer_payments_values;
            ALTER TABLE customer_payments ADD CONSTRAINT customer_payments_values CHECK (amount > 0 AND method IN ('cash', 'check') AND (method = 'cash' OR reference_no IS NOT NULL));
            ALTER TABLE customer_refunds DROP CONSTRAINT customer_refunds_values;
            ALTER TABLE customer_refunds ADD CONSTRAINT customer_refunds_values CHECK (amount > 0 AND method IN ('cash', 'check') AND (method = 'cash' OR reference_no IS NOT NULL));
        SQL);
    }
};

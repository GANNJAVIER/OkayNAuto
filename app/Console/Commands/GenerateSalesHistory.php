<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads (or removes) the generated sales history: CALL generate_sales_history()
 * in PostgreSQL, as the owner of the tables. See the
 * 2026_12_15_000300_create_sales_history_generator migration.
 *
 *   php artisan okaynauto:generate-history             1,000,000 receipts, Jan 1 2024 to now
 *   php artisan okaynauto:generate-history --total=5000
 *   php artisan okaynauto:generate-history --remove
 */
class GenerateSalesHistory extends Command
{
    protected $signature = 'okaynauto:generate-history
        {--total=1000000 : How many receipts}
        {--from=2024-01-01 : First day}
        {--remove : Remove the generated history instead}';

    protected $description = 'Generate the sales history with generate_series() (or remove it)';

    public function handle(): int
    {
        $db = DB::connection('pgsql_owner');
        $db->statement("SET okaynauto.maintenance = 'on'");
        $db->statement("SET statement_timeout = '0'");
        $started = microtime(true);

        if ($this->option('remove')) {
            $db->statement('CALL remove_sales_history()');
            $this->info(sprintf('Generated history removed in %.1f s.', microtime(true) - $started));

            return self::SUCCESS;
        }

        $total = (int) $this->option('total');
        $this->info("Generating $total receipts from {$this->option('from')} to now (this takes a few minutes for 1,000,000)…");
        $db->statement('CALL generate_sales_history(p_total => ?, p_from => ?::date)', [$total, $this->option('from')]);

        $counts = $db->selectOne(<<<'SQL'
            SELECT (SELECT count(*) FROM sales WHERE id >= 1000001) AS sales,
                   (SELECT count(*) FROM sale_items WHERE sale_id >= 1000001) AS items,
                   (SELECT count(*) FROM sales WHERE id >= 1000001 AND payment_type = 'credit') AS credit,
                   (SELECT count(*) FROM customer_payments WHERE id >= 1000001) AS payments,
                   (SELECT count(*) FROM stock_movements WHERE reference ~ '^SR-1[0-9]{6}$') AS movements,
                   (SELECT min(sold_at) FROM sales WHERE id >= 1000001) AS first,
                   (SELECT max(sold_at) FROM sales WHERE id >= 1000001) AS last,
                   pg_size_pretty(pg_total_relation_size('sales') + pg_total_relation_size('sale_items')) AS size
            SQL);

        $this->table(['What', 'Rows'], [
            ['Receipts (sales)', number_format($counts->sales)],
            ['Receipt lines (sale_items)', number_format($counts->items)],
            ['  of which credit sales', number_format($counts->credit)],
            ['Customer payments for them', number_format($counts->payments)],
            ['Stock movements (Dec 1 onward)', number_format($counts->movements)],
        ]);
        $this->info(sprintf('From %s to %s; sales + lines now take %s. Done in %.1f s.',
            $counts->first, $counts->last, $counts->size, microtime(true) - $started));

        return self::SUCCESS;
    }
}

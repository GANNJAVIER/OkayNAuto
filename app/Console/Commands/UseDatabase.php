<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * High availability, the website's side of a failover: points the website at
 * another database computer (DB_HOST in .env) once that computer's database is
 * the primary. It refuses a standby that has not been promoted yet, because the
 * website could show data there but not save.
 *
 *   php artisan okaynauto:use-database 192.168.254.151   after promoting laptop B
 *   php artisan okaynauto:use-database ::1               back to this computer
 *
 * See docs/HIGH-AVAILABILITY.md.
 */
class UseDatabase extends Command
{
    protected $signature = 'okaynauto:use-database {host : Address of the database computer (::1 for this computer)}
        {--force : Switch even if the database cannot be checked}';

    protected $description = 'Point the website at another database computer (after a failover)';

    public function handle(): int
    {
        $host = trim($this->argument('host'));
        if (! preg_match('/^[A-Za-z0-9.:\-]+$/', $host)) {
            $this->error("Not an address: $host");

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->isPrimary($host)) {
            return self::FAILURE;
        }

        $env = base_path('.env');
        $text = file_get_contents($env);
        $count = 0;
        $text = preg_replace('/^DB_HOST=.*$/m', 'DB_HOST='.$host, $text, 1, $count);
        if ($count !== 1) {
            $this->error('.env has no DB_HOST line to change.');

            return self::FAILURE;
        }
        file_put_contents($env, $text);
        Artisan::call('config:clear');

        $this->info("The website now uses the database on $host. Reload the page in the browser.");

        return self::SUCCESS;
    }

    /** Connects to $host as the website does and checks its database accepts saves. */
    private function isPrimary(string $host): bool
    {
        Config::set('database.connections.okn_target', ['host' => $host] + config('database.connections.pgsql'));
        try {
            $db = DB::connection('okn_target');
            $db->statement("SET statement_timeout = '5s'");
            $standby = (bool) $db->selectOne('SELECT pg_is_in_recovery() AS standby')->standby;
            $sales = $db->table('sales')->count();
        } catch (Throwable $e) {
            $this->error("Cannot reach the database on $host: ".strtok($e->getMessage(), "\n"));

            return false;
        } finally {
            DB::purge('okn_target');
        }

        if ($standby) {
            $this->error("The database on $host is still a standby (read-only). Promote it first: SELECT pg_promote(); on that computer.");

            return false;
        }
        $this->line("The database on $host is a primary with ".number_format($sales).' sales.');

        return true;
    }
}

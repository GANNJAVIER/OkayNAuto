<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Throwable;

/**
 * Makes the website sign in to PostgreSQL as okaynauto_web (limited
 * privileges) instead of the owner of the tables.
 *
 * It gives okaynauto_web a new random password and writes .env:
 * DB_OWNER_USERNAME / DB_OWNER_PASSWORD keep the owner's login (for
 * migrations), DB_USERNAME / DB_PASSWORD become okaynauto_web's. The password
 * is never shown; .env.backup keeps the previous .env. Run it once per
 * computer, after php artisan migrate.
 */
class AppDatabaseLogin extends Command
{
    protected $signature = 'okaynauto:app-login {--force : Give okaynauto_web a new password even if the website already uses it}';

    protected $description = 'Make the website sign in to PostgreSQL as okaynauto_web (limited privileges)';

    private const LOGIN = 'okaynauto_web';

    public function handle(): int
    {
        $path = base_path('.env');
        $env = file_get_contents($path);
        $current = $this->value($env, 'DB_USERNAME');

        if ($current === self::LOGIN && ! $this->option('force')) {
            $this->info('The website already signs in as '.self::LOGIN.'. Use --force for a new password.');

            return self::SUCCESS;
        }

        $owner = DB::connection('pgsql_owner');
        if (! $owner->selectOne('SELECT 1 AS ok FROM pg_roles WHERE rolname = ?', [self::LOGIN])) {
            $this->error('Role '.self::LOGIN.' does not exist yet: run php artisan migrate first.');

            return self::FAILURE;
        }

        $password = Str::password(40, symbols: false);
        $owner->statement('ALTER ROLE '.self::LOGIN.' WITH LOGIN PASSWORD '.$owner->getPdo()->quote($password));

        // Check the new login works before touching .env.
        $config = config('database.connections.pgsql_owner');
        try {
            new PDO("pgsql:host={$config['host']};port={$config['port']};dbname={$config['database']}", self::LOGIN, $password);
        } catch (Throwable $e) {
            $this->error('PostgreSQL refused the new login: '.$e->getMessage());

            return self::FAILURE;
        }

        copy($path, base_path('.env.backup'));
        if ($this->value($env, 'DB_OWNER_USERNAME') === null || $this->value($env, 'DB_OWNER_USERNAME') === '') {
            // Keep the owner's login exactly as it was written (quotes included).
            $env = $this->set($env, 'DB_OWNER_USERNAME', $this->raw($env, 'DB_USERNAME'));
            $env = $this->set($env, 'DB_OWNER_PASSWORD', $this->raw($env, 'DB_PASSWORD'));
        }
        $env = $this->set($env, 'DB_USERNAME', self::LOGIN);
        $env = $this->set($env, 'DB_PASSWORD', $password);
        file_put_contents($path, $env);
        $this->call('config:clear');

        $this->info('The website now signs in as '.self::LOGIN.'. The owner login is kept as DB_OWNER_USERNAME for migrations; the old .env is in .env.backup.');

        return self::SUCCESS;
    }

    private function raw(string $env, string $key): string
    {
        return preg_match('/^'.$key.'=(.*)$/m', $env, $m) ? rtrim($m[1], "\r") : '';
    }

    private function value(string $env, string $key): ?string
    {
        return preg_match('/^'.$key.'=(.*)$/m', $env, $m) ? trim(rtrim($m[1], "\r"), '"\'') : null;
    }

    private function set(string $env, string $key, string $value): string
    {
        if (preg_match('/^'.$key.'=.*$/m', $env)) {
            return preg_replace_callback('/^'.$key.'=.*$/m', fn () => "$key=$value", $env, 1);
        }

        // New keys go right after DB_PASSWORD.
        return preg_replace_callback('/^DB_PASSWORD=.*$/m', fn ($m) => rtrim($m[0], "\r")."\n$key=$value", $env, 1);
    }
}

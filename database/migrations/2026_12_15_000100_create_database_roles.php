<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Database roles and privileges (least privilege).
 *
 *   okaynauto              owns the tables; migrations and seeders only (pgsql_owner connection)
 *   okaynauto_web          LOGIN: the website. Member of okn_app, and may SET ROLE to the staff roles
 *   okn_app                base privileges of the website
 *   okn_owner              \
 *   okn_cashier             } one per app role; the website switches to the signed-in user's role
 *   okn_inventory_billing  /  on every request (App\Http\Middleware\UseDatabaseRole)
 *   okn_readonly           SELECT only, for reports and checking the standby server
 *
 * Roles belong to the whole PostgreSQL server, so they are created only if
 * missing and never dropped here (the test database shares them).
 *
 * For now okn_app may still INSERT, UPDATE and DELETE on the business tables:
 * those privileges are revoked table by table as the writes move into stored
 * procedures. Already now it can never change or delete an audit entry or a
 * stock movement, truncate, alter or drop anything, or create objects.
 */
return new class extends Migration
{
    /** Group roles (NOLOGIN), and the staff roles that inherit okn_app. */
    public const GROUPS = ['okn_app', 'okn_readonly', 'okn_owner', 'okn_cashier', 'okn_inventory_billing'];

    public const STAFF = ['okn_owner', 'okn_cashier', 'okn_inventory_billing'];

    public const WEB_LOGIN = 'okaynauto_web';

    /** Append-only tables: rows are added, never changed or removed. */
    public const APPEND_ONLY = ['audit_logs', 'stock_movements', 'sign_in_attempts'];

    public function up(): void
    {
        $owner = DB::selectOne('SELECT current_user AS name')->name;
        $database = DB::selectOne('SELECT current_database() AS name')->name;

        foreach (self::GROUPS as $role) {
            $this->createRole($role, 'NOLOGIN');
        }
        // Staff roles inherit the website's base privileges.
        foreach (self::STAFF as $role) {
            DB::statement("GRANT okn_app TO $role");
        }
        // The website's own login: no password until okaynauto:app-login sets one.
        $this->createRole(self::WEB_LOGIN, 'LOGIN INHERIT NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS CONNECTION LIMIT 50');
        DB::statement('GRANT okn_app TO '.self::WEB_LOGIN);
        // It may switch to a staff role (SET ROLE) but does not hold their privileges otherwise.
        DB::statement('GRANT '.implode(', ', self::STAFF).' TO '.self::WEB_LOGIN.' WITH INHERIT FALSE, SET TRUE');

        // Database and schema: nobody but these roles may connect or use the schema; nobody may create objects.
        DB::statement(sprintf('REVOKE ALL ON DATABASE %s FROM PUBLIC', $this->ident($database)));
        DB::statement(sprintf('GRANT CONNECT ON DATABASE %s TO okn_app, okn_readonly', $this->ident($database)));
        DB::statement('REVOKE ALL ON SCHEMA public FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA public TO okn_app, okn_readonly');

        // Tables and sequences that exist now.
        DB::statement('REVOKE ALL ON ALL TABLES IN SCHEMA public FROM PUBLIC');
        DB::statement('GRANT SELECT ON ALL TABLES IN SCHEMA public TO okn_readonly, okn_app');
        DB::statement('GRANT INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO okn_app');
        DB::statement('REVOKE UPDATE, DELETE ON '.implode(', ', self::APPEND_ONLY).' FROM okn_app');
        DB::statement('REVOKE INSERT, UPDATE, DELETE ON migrations FROM okn_app');
        DB::statement('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO okn_app');
        DB::statement('GRANT SELECT ON ALL SEQUENCES IN SCHEMA public TO okn_readonly');
        // Functions are executed only where a later migration grants it.
        DB::statement('REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA public FROM PUBLIC');

        // Tables, sequences and functions created later by the owner get the same treatment.
        $for = 'ALTER DEFAULT PRIVILEGES FOR ROLE '.$this->ident($owner).' IN SCHEMA public';
        DB::statement("$for GRANT SELECT ON TABLES TO okn_readonly, okn_app");
        DB::statement("$for GRANT INSERT, UPDATE, DELETE ON TABLES TO okn_app");
        DB::statement("$for GRANT USAGE, SELECT ON SEQUENCES TO okn_app");
        DB::statement("$for GRANT SELECT ON SEQUENCES TO okn_readonly");
        DB::statement("$for REVOKE EXECUTE ON FUNCTIONS FROM PUBLIC");
        DB::statement("$for REVOKE EXECUTE ON ROUTINES FROM PUBLIC");
    }

    public function down(): void
    {
        // Roles are shared by every database on the server: they stay. Give the
        // privileges back to PUBLIC's defaults so the owner login works alone.
        $database = DB::selectOne('SELECT current_database() AS name')->name;
        DB::statement(sprintf('GRANT CONNECT, TEMPORARY ON DATABASE %s TO PUBLIC', $this->ident($database)));
        DB::statement('REVOKE ALL ON ALL TABLES IN SCHEMA public FROM okn_app, okn_readonly');
        DB::statement('REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM okn_app, okn_readonly');
    }

    private function createRole(string $role, string $options): void
    {
        DB::statement(<<<SQL
            DO \$\$ BEGIN
                IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '$role') THEN
                    CREATE ROLE $role $options;
                END IF;
            END \$\$
            SQL);
    }

    private function ident(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }
};

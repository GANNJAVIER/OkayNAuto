<?php

namespace Tests\Feature\Database;

use App\Http\Middleware\UseDatabaseRole;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Least privilege in PostgreSQL itself (the database-roles migration): the
 * website signs in as okaynauto_web, not as the owner of the tables, and each
 * request runs as the signed-in user's role.
 */
class DatabaseRolesTest extends TestCase
{
    public function test_the_website_signs_in_with_a_limited_login(): void
    {
        $login = DB::selectOne('SELECT session_user AS name, r.rolsuper, r.rolcreaterole, r.rolcreatedb, r.rolreplication, r.rolbypassrls
            FROM pg_roles r WHERE r.rolname = session_user');

        $this->assertSame('okaynauto_web', $login->name);
        $this->assertFalse($login->rolsuper || $login->rolcreaterole || $login->rolcreatedb || $login->rolreplication || $login->rolbypassrls);
        $this->assertNotSame('okaynauto_web', DB::connection('pgsql_owner')->selectOne('SELECT current_user AS name')->name);
    }

    public function test_each_request_runs_as_the_signed_in_users_role(): void
    {
        foreach (['owner' => 'okn_owner', 'maricel' => 'okn_cashier', 'ana.reyes' => 'okn_inventory_billing'] as $user => $role) {
            $this->signOut()->flushSession();
            $this->actingAs($this->user($user))->get('/dashboard')->assertOk();
            $this->assertSame($role, UseDatabaseRole::current(), "$user's requests");
        }

        $this->signOut()->flushSession();
        $this->get('/login')->assertOk();
        $this->assertSame('okaynauto_web', UseDatabaseRole::current(), 'a guest stays on the base role');
    }

    public function test_the_website_cannot_change_the_structure_or_rewrite_history(): void
    {
        $this->assertRefused('CREATE TABLE probe (x int)', 'permission denied for schema public');
        $this->assertRefused('TRUNCATE sales CASCADE', 'permission denied for table');
        $this->assertRefused('DROP TABLE customers', 'must be owner of table customers');
        $this->assertRefused('ALTER TABLE products ADD COLUMN probe int', 'must be owner of table products');
        $this->assertRefused('DELETE FROM stock_movements WHERE id = 1', 'permission denied for table stock_movements');
        $this->assertRefused('DELETE FROM sign_in_attempts', 'permission denied for table sign_in_attempts');
        $this->assertRefused("INSERT INTO migrations (migration, batch) VALUES ('x', 99)", 'permission denied for table migrations');
        $this->assertRefused('CREATE ROLE probe', 'permission denied to create role');
        // It may switch only to the three staff roles (the app picks the signed-in user's),
        // never to the owner of the tables or to a superuser.
        $owner = DB::connection('pgsql_owner')->selectOne('SELECT current_user AS name')->name;
        foreach ([$owner, 'postgres', 'okn_readonly'] as $role) {
            $this->assertRefused("SET ROLE \"$role\"", 'permission denied to set role');
        }
    }

    public function test_the_read_only_role_only_reads(): void
    {
        $owner = DB::connection('pgsql_owner');
        $owner->beginTransaction();
        try {
            $owner->statement('SET LOCAL ROLE okn_readonly');
            $this->assertGreaterThan(0, $owner->table('products')->count());
            $owner->statement('SAVEPOINT probe');
            try {
                $owner->table('products')->where('id', 1)->update(['name' => 'x']);
                $this->fail('okn_readonly changed a product.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('permission denied for table products', $e->getMessage());
            }
        } finally {
            $owner->rollBack();
        }
    }

    public function test_nobody_else_may_connect_or_create_objects(): void
    {
        $acl = DB::selectOne('SELECT datacl::text AS acl FROM pg_database WHERE datname = current_database()')->acl;
        $this->assertDoesNotMatchRegularExpression('/[{,]=/', $acl, 'PUBLIC has no privileges on the database');
        $this->assertFalse((bool) DB::selectOne("SELECT has_schema_privilege('public', 'public', 'CREATE') AS ok")->ok);
        $this->assertFalse((bool) DB::selectOne("SELECT has_table_privilege('public', 'customers', 'SELECT') AS ok")->ok);
    }

    private function assertRefused(string $sql, string $error): void
    {
        DB::statement('SAVEPOINT probe');
        try {
            DB::statement($sql);
            $this->fail("The website was allowed to run: $sql");
        } catch (QueryException $e) {
            $this->assertStringContainsString($error, $e->getMessage(), $sql);
        } finally {
            DB::statement('ROLLBACK TO SAVEPOINT probe');
        }
    }
}

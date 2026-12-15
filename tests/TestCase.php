<?php

namespace Tests;

use App\Http\Middleware\UseDatabaseRole;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Every test runs against the okaynauto_test PostgreSQL database: it is built
 * and seeded with the sample records once per run, and each test's changes
 * are rolled back afterwards (RefreshDatabase). Tests are signed in as the
 * sample owner; use actingAs() for another account, or signOut() for a guest.
 *
 * Like the website, a test may only read the tables and run the procedures of
 * the signed-in user's role (actingAs() switches the database role as the
 * UseDatabaseRole middleware does). Test data that the screens cannot make is
 * written inside asFixtures(), as the test-only role okn_test_fixtures.
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Seed the sample records (Database\Seeders\DatabaseSeeder) after migrating. */
    protected bool $seed = true;

    /** The test database is built by the owner of the tables; the tests themselves sign in as the website. */
    protected function migrateFreshUsing(): array
    {
        return [
            '--drop-views' => $this->shouldDropViews(),
            '--drop-types' => $this->shouldDropTypes(),
            '--seed' => $this->shouldSeed(),
            '--database' => 'pgsql_owner',
        ];
    }

    /** The day the sample records are written around: due dates, overdue days and aging depend on it. */
    public const TODAY = '2026-12-07';

    /** The test-only role that may write test data (granted once per run, in the test database only). */
    public const FIXTURES = 'okn_test_fixtures';

    private static bool $fixturesGranted = false;

    protected function setUp(): void
    {
        parent::setUp();

        // The sample records are written around 7 Dec 2026, so the app runs on that
        // day. The database cannot be pinned: what it stamps uses databaseNow().
        Carbon::setTestNow(self::TODAY.' 10:00:00');

        $this->grantFixtures();
        $this->actingAs($this->user('owner'));
    }

    /** The database's own clock (the real date): it dates saved rows and checks "not in the past/future". */
    protected function databaseNow(): Carbon
    {
        return Carbon::parse(DB::selectOne("SELECT to_char(now(), 'YYYY-MM-DD HH24:MI:SS') AS at")->at);
    }

    /**
     * Signs in, and acts as that user's database role from now on (UseDatabaseRole).
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        parent::actingAs($user, $guard);
        $role = $user instanceof User ? UseDatabaseRole::ROLES[$user->role->value] : null;
        DB::statement($role ? "SET ROLE $role" : 'RESET ROLE');

        return $this;
    }

    /**
     * Writes test data directly, as okn_test_fixtures (the website itself cannot).
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    protected function asFixtures(callable $write): mixed
    {
        $role = DB::selectOne('SELECT current_user AS name')->name;
        DB::statement('SET ROLE '.self::FIXTURES);
        // A refused write aborts the transaction; rolling it back (or back to its
        // savepoint) also undoes the SET ROLE, so the role is set back only on success.
        $result = $write();
        DB::statement($role === config('database.connections.pgsql.username') ? 'RESET ROLE' : "SET ROLE \"$role\"");

        return $result;
    }

    private function grantFixtures(): void
    {
        if (self::$fixturesGranted) {
            return;
        }
        $owner = DB::connection('pgsql_owner');
        $web = config('database.connections.pgsql.username');
        $fixtures = self::FIXTURES;
        if (! $owner->selectOne('SELECT 1 AS ok FROM pg_roles WHERE rolname = ?', [$fixtures])) {
            $owner->statement("CREATE ROLE $fixtures NOLOGIN");
        }
        $owner->statement("GRANT okn_app TO $fixtures");
        $owner->statement("GRANT INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO $fixtures");
        $owner->statement("GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO $fixtures");
        $owner->statement("GRANT $fixtures TO \"$web\" WITH INHERIT FALSE, SET TRUE");
        self::$fixturesGranted = true;
    }

    protected function user(string $username): User
    {
        return User::query()->where('username', $username)->firstOrFail();
    }

    /**
     * Opens a screen the way a reviewer would: the sign-in page as a guest,
     * everything else as the signed-in account.
     */
    protected function visit(string $uri): TestResponse
    {
        if (! str_starts_with($uri, '/login')) {
            return $this->get($uri);
        }
        $user = $this->app['auth']->user();
        $response = $this->signOut()->get($uri);
        if ($user) {
            $this->actingAs($user);
        }

        return $response;
    }

    protected function signOut(): static
    {
        $this->app['auth']->guard()->logout();

        return $this;
    }
}

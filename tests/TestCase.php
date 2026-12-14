<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

/**
 * Every test runs against the okaynauto_test PostgreSQL database: it is built
 * and seeded with the sample records once per run, and each test's changes
 * are rolled back afterwards (RefreshDatabase). Tests are signed in as the
 * sample owner; use actingAs() for another account, or signOut() for a guest.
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

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->user('owner'));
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

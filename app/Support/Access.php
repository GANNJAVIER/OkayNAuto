<?php

namespace App\Support;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Can the signed-in account open a route? Each route names its permission
 * with ->middleware('can:<permission>') (routes/modules/*.php); this reads it
 * back, so the menu, the buttons and the pages always agree.
 *
 * In views: @canopen('sales.create') … @endcanopen
 */
class Access
{
    /** @var array<string, array<int, string>> route name => abilities, read once */
    private static array $abilities = [];

    public static function route(string $name): bool
    {
        foreach (self::abilities($name) as $ability) {
            if (Gate::denies($ability)) {
                return false;
            }
        }

        return auth()->check();
    }

    /**
     * The permissions a route asks for ("can:inventory_view" => inventory_view).
     *
     * @return array<int, string>
     */
    public static function abilities(string $name): array
    {
        if (! isset(self::$abilities[$name])) {
            $route = Route::getRoutes()->getByName($name);
            abort_if($route === null, 500, "Unknown route [$name].");

            self::$abilities[$name] = collect($route->gatherMiddleware())
                ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'can:'))
                ->map(fn (string $middleware) => explode(',', substr($middleware, 4))[0])
                ->values()->all();
        }

        return self::$abilities[$name];
    }
}

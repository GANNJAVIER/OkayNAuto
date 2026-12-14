<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs each request's database work as the signed-in user's database role
 * (SET ROLE okn_owner / okn_cashier / okn_inventory_billing), so PostgreSQL
 * itself enforces what that role may do. Guests (the sign-in page) stay on the
 * website's base role, okn_app. See the database-roles migration.
 */
class UseDatabaseRole
{
    public const ROLES = [
        'owner' => 'okn_owner',
        'cashier' => 'okn_cashier',
        'inventory_billing' => 'okn_inventory_billing',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $role = $request->user()?->role;
        $name = $role instanceof Role ? self::ROLES[$role->value] : null;

        // RESET ROLE also undoes a role left over from an earlier request on the same connection.
        DB::statement($name ? "SET ROLE $name" : 'RESET ROLE');

        return $next($request);
    }

    /** The database role the current connection is acting as. */
    public static function current(): string
    {
        return DB::selectOne('SELECT current_user AS name')->name;
    }
}

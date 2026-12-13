<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionLevel;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Services\Admin\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * What each role may do. The Owner role always has full access, so only the
 * Cashier and Inventory/Billing roles are edited (the routes only accept those).
 *
 * Saved through RoleService, which writes each change to the audit trail.
 */
class RoleController extends Controller
{
    public function __construct(private RoleService $roles) {}

    public function index(Request $request): View
    {
        return view('admin.roles.index', [
            'roles' => $this->roles->roles(),
            'permissions' => $this->roles->permissions(),
            'loadError' => $request->query('preview') === 'error',
        ]);
    }

    public function edit(string $role): View
    {
        $role = Role::from($role);

        return view('admin.roles.edit', [
            'role' => $this->roles->role($role),
            'permissions' => $this->roles->permissions(),
        ]);
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        $role = Role::from($role);
        $permissions = $this->roles->permissions()->keyBy('key');

        // One pass, so every problem is shown at once.
        Validator::make($request->all(), [
            'permissions' => ['required', 'array'],
            'permissions.*' => [Rule::enum(PermissionLevel::class)],
        ], [
            'permissions.required' => 'Choose a level for each permission.',
            'permissions.*.enum' => 'Choose Allowed, Owner approval or No access.',
        ])->after(function ($validator) use ($request, $permissions) {
            $submitted = (array) $request->input('permissions', []);

            foreach ($permissions as $key => $permission) {
                $level = $submitted[$key] ?? null;

                if ($level === null) {
                    $validator->errors()->add("permissions.$key", "Choose a level for \"{$permission->action}\".");
                } elseif ($permission->locked && $level !== PermissionLevel::None->value) {
                    $validator->errors()->add("permissions.$key", "\"{$permission->action}\" is for the owner only.");
                }
            }
            if ($unknown = array_diff_key($submitted, $permissions->all())) {
                $validator->errors()->add('permissions', 'Unknown permission: '.implode(', ', array_keys($unknown)).'.');
            }
        })->validate();

        $this->roles->save($role, (array) $request->input('permissions'));

        return redirect()->route('admin.roles.index')
            ->with('success', "Permissions for {$role->label()} saved. They apply at once.");
    }

    public function reset(string $role): RedirectResponse
    {
        $role = Role::from($role);

        $this->roles->reset($role);

        return redirect()->route('admin.roles.index')
            ->with('success', "Permissions for {$role->label()} reset to the defaults.");
    }
}

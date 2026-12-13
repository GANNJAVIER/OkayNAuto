<?php

namespace App\Models;

use App\Enums\PermissionLevel;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Services\Admin\RoleService;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A staff account. People sign in with their username. Accounts are never
 * deleted; App\Services\Admin\UserService makes every change (and writes the
 * audit trail), so nothing is mass-assignable here.
 *
 * @property int $id
 * @property string $name
 * @property string $username
 * @property Role $role
 * @property UserStatus $status
 * @property bool $must_change_password
 * @property int $failed_attempts
 */
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'status' => UserStatus::class,
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'locked_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    /**
     * This account's level for one permission of RoleService::catalog():
     * Allowed, Owner approval or No access. Pages and buttons use the gates
     * (@can('sales_discount'), ->middleware('can:sales_record')); a module asks
     * this when it must know whether the owner still has to approve.
     */
    public function permission(string $key): PermissionLevel
    {
        return app(RoleService::class)->level($this->role, $key);
    }

    /** The account may start this action, but the owner must approve it. */
    public function needsApproval(string $key): bool
    {
        return $this->permission($key) === PermissionLevel::Approval;
    }
}

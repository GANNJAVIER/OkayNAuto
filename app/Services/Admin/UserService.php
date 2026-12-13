<?php

namespace App\Services\Admin;

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Enums\SignInResult;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * System Administration > Users: staff accounts, their roles, sign-in
 * history and the activity each one recorded (from the audit trail).
 *
 * Reads the users, sign_in_attempts and audit_logs tables and returns plain
 * objects in the shape the views were built with (dates as "Y-m-d H:i",
 * role and status as enums). Every change goes through a method here, inside
 * a transaction, and is written to the audit trail.
 */
class UserService
{
    /** Failed sign-ins in a row before an account is locked (Settings > Security can change it). */
    public const MAX_FAILED_ATTEMPTS = 5;

    /** Minimum length of a password or temporary password (Settings > Security can change it). */
    public const MIN_PASSWORD_LENGTH = 8;

    public function __construct(private SettingService $settings, private AuditLogService $audit) {}

    public function maxFailedAttempts(): int
    {
        return (int) $this->settings->value('security', 'max_failed_attempts', self::MAX_FAILED_ATTEMPTS);
    }

    public function minPasswordLength(): int
    {
        return (int) $this->settings->value('security', 'min_password_length', self::MIN_PASSWORD_LENGTH);
    }

    /**
     * User list, optionally filtered.
     *
     * @param  array{q?: ?string, role?: ?string, status?: ?string}  $filters
     */
    public function users(array $filters = []): Collection
    {
        $q = mb_strtolower(trim($filters['q'] ?? ''));

        return $this->all()
            ->when($q !== '', fn ($users) => $users->filter(fn ($user) => str_contains(
                mb_strtolower("{$user->name} {$user->username} {$user->phone} {$user->email}"), $q,
            )))
            ->when($filters['role'] ?? null, fn ($users, $role) => $users->filter(fn ($user) => $user->role->value === $role))
            ->when($filters['status'] ?? null, fn ($users, $status) => $users->filter(fn ($user) => $user->status->value === $status))
            ->values();
    }

    /**
     * One user with activity, sign-in history and summary counts, or null.
     */
    public function find(int $id): ?object
    {
        $user = $this->all()->firstWhere('id', $id);
        if (! $user) {
            return null;
        }

        $today = Carbon::parse(SampleData::TODAY);
        $user->activity = DB::table('audit_logs')->where('user_id', $id)->orderByDesc('at')->orderByDesc('id')->get()
            ->map(function (object $row) {
                $event = AuditEvent::from($row->event);

                return (object) [
                    'at' => self::time($row->at), 'module' => $row->module, 'action' => $row->action,
                    'reference' => $row->reference, 'amount' => null, 'status' => $event->label(), 'variant' => $event->color(),
                ];
            });
        $user->sign_ins = DB::table('sign_in_attempts')->where('user_id', $id)->orderByDesc('at')->orderByDesc('id')->get()
            ->map(fn (object $row) => (object) [
                'at' => self::time($row->at), 'result' => SignInResult::from($row->result), 'device' => $row->device, 'ip' => $row->ip,
            ]);
        $user->transactions_month = $user->activity
            ->filter(fn ($row) => Carbon::parse($row->at)->isSameMonth($today))->count();
        $user->sign_ins_30d = $user->sign_ins
            ->filter(fn ($row) => $row->result === SignInResult::Success && Carbon::parse($row->at)->gte($today->copy()->subDays(30)))->count();
        $user->failed_7d = $user->sign_ins
            ->filter(fn ($row) => $row->result !== SignInResult::Success && Carbon::parse($row->at)->gte($today->copy()->subDays(7)))->count();

        return $user;
    }

    /**
     * Checks a sign-in attempt and records it. A wrong password counts towards
     * the lock; the account locks at maxFailedAttempts() wrong passwords in a row
     * and stays locked until the owner unlocks it or sets a new password. A wrong
     * username gets the same answer as a wrong password.
     *
     * @return array{0: SignInResult, 1: ?User}
     */
    public function signIn(string $username, string $password, ?string $ip = null, ?string $device = null): array
    {
        $username = mb_strtolower(trim($username));

        return DB::transaction(function () use ($username, $password, $ip, $device) {
            $user = User::query()->whereRaw('lower(username) = ?', [$username])->lockForUpdate()->first();
            $record = fn (SignInResult $result) => DB::table('sign_in_attempts')->insert([
                'user_id' => $user?->id, 'username' => mb_substr($username, 0, 50), 'result' => $result->value,
                'ip' => $ip, 'device' => $device, 'at' => now(),
            ]);

            if (! $user) {
                $record(SignInResult::WrongPassword);

                return [SignInResult::WrongPassword, null];
            }
            if ($user->status === UserStatus::Locked) {
                $record(SignInResult::Locked);

                return [SignInResult::Locked, null];
            }
            if (! $user->status->canSignIn()) {
                $record(SignInResult::Blocked);

                return [SignInResult::Blocked, null];
            }

            if (! Hash::check($password, $user->password)) {
                $user->failed_attempts++;
                $locked = $user->failed_attempts >= $this->maxFailedAttempts();
                if ($locked) {
                    $user->status = UserStatus::Locked;
                    $user->locked_at = now();
                }
                $user->save();
                $record(SignInResult::WrongPassword);

                if ($locked) {
                    $this->audit->record('Users', AuditEvent::Security, 'Account locked', $user->username,
                        "{$user->failed_attempts} wrong passwords in a row.", userId: $user->id);

                    return [SignInResult::Locked, null];
                }

                return [SignInResult::WrongPassword, null];
            }

            if (Hash::needsRehash($user->password)) {
                $user->password = $password;
            }
            $user->forceFill(['failed_attempts' => 0, 'last_login_at' => now(), 'last_login_device' => $device])->save();
            $record(SignInResult::Success);
            $this->audit->record('Users', AuditEvent::Security, 'Signed in', $user->username, userId: $user->id);

            return [SignInResult::Success, $user];
        });
    }

    /**
     * Usernames already taken, except the given user's own.
     *
     * @return array<int, string>
     */
    public function usernames(?int $except = null): array
    {
        return DB::table('users')->when($except, fn ($q) => $q->where('id', '!=', $except))->pluck('username')->all();
    }

    /**
     * Active owners. The last one cannot be deactivated or lose the Owner role,
     * or nobody could manage users any more.
     */
    public function activeOwners(): Collection
    {
        return $this->all()->filter(fn ($user) => $user->role === Role::Owner && $user->status === UserStatus::Active)->values();
    }

    /**
     * @param  array{name: string, username: string, role: string, phone?: ?string, email?: ?string, notes?: ?string, password: string, must_change_password?: bool}  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = new User;
            $user->forceFill([
                'name' => $data['name'], 'username' => mb_strtolower($data['username']), 'role' => Role::from($data['role']),
                'status' => UserStatus::Active, 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null,
                'notes' => $data['notes'] ?? null, 'password' => $data['password'],
                'must_change_password' => (bool) ($data['must_change_password'] ?? true), 'created_by' => auth()->id(),
            ])->save();

            $this->audit->record('Users', AuditEvent::Created, 'Created user account', $user->username, $user->name, [
                ['field' => 'Role', 'old' => null, 'new' => $user->role->label()],
                ['field' => 'Must change password', 'old' => null, 'new' => $user->must_change_password ? 'Yes' : 'No'],
            ]);

            return $user;
        });
    }

    /**
     * @param  array{name: string, username: string, role: string, phone?: ?string, email?: ?string, notes?: ?string}  $data
     */
    public function update(int $id, array $data): void
    {
        DB::transaction(function () use ($id, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $labels = ['name' => 'Full name', 'username' => 'Username', 'role' => 'Role', 'phone' => 'Phone', 'email' => 'Email', 'notes' => 'Notes'];
            $new = [
                'name' => $data['name'], 'username' => mb_strtolower($data['username']), 'role' => Role::from($data['role']),
                'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null, 'notes' => $data['notes'] ?? null,
            ];

            $changes = [];
            foreach ($new as $field => $value) {
                $old = $user->{$field};
                $show = fn ($v) => $v instanceof Role ? $v->label() : $v;
                if ($show($old) !== $show($value)) {
                    $changes[] = ['field' => $labels[$field], 'old' => $show($old), 'new' => $show($value)];
                }
            }
            if (! $changes) {
                return;
            }

            $user->forceFill($new)->save();
            $this->audit->record('Users', AuditEvent::Updated, 'Changed user account', $user->username, $user->name, $changes);
        });
    }

    public function deactivate(int $id, string $reason): void
    {
        DB::transaction(function () use ($id, $reason) {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $old = $user->status;
            $user->forceFill([
                'status' => UserStatus::Inactive, 'deactivated_at' => now(), 'deactivated_by' => auth()->id(), 'deactivation_reason' => $reason,
            ])->save();
            $this->audit->record('Users', AuditEvent::Voided, 'Deactivated user account', $user->username, $user->name,
                [['field' => 'Status', 'old' => $old->label(), 'new' => UserStatus::Inactive->label()]], $reason);
        });
    }

    public function reactivate(int $id): void
    {
        DB::transaction(function () use ($id) {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $user->forceFill([
                'status' => UserStatus::Active, 'failed_attempts' => 0, 'locked_at' => null,
                'deactivated_at' => null, 'deactivated_by' => null, 'deactivation_reason' => null,
            ])->save();
            $this->audit->record('Users', AuditEvent::Updated, 'Reactivated user account', $user->username, $user->name,
                [['field' => 'Status', 'old' => UserStatus::Inactive->label(), 'new' => UserStatus::Active->label()]]);
        });
    }

    public function unlock(int $id): void
    {
        DB::transaction(function () use ($id) {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $user->forceFill(['status' => UserStatus::Active, 'failed_attempts' => 0, 'locked_at' => null])->save();
            $this->audit->record('Users', AuditEvent::Security, 'Unlocked user account', $user->username, $user->name,
                [['field' => 'Status', 'old' => UserStatus::Locked->label(), 'new' => UserStatus::Active->label()]]);
        });
    }

    /**
     * The owner sets a temporary password; a locked account is unlocked too.
     */
    public function setTemporaryPassword(int $id, string $password, bool $mustChange): void
    {
        DB::transaction(function () use ($id, $password, $mustChange) {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $wasLocked = $user->status === UserStatus::Locked;
            $user->forceFill([
                'password' => $password, 'must_change_password' => $mustChange, 'password_changed_at' => now(),
                'failed_attempts' => 0, 'locked_at' => null, 'status' => UserStatus::Active,
            ])->save();
            $this->audit->record('Users', AuditEvent::Security, 'Set temporary password', $user->username, $user->name,
                $wasLocked ? [['field' => 'Status', 'old' => UserStatus::Locked->label(), 'new' => UserStatus::Active->label()]] : []);
        });
    }

    /**
     * A user changes their own password (after signing in with a temporary one).
     */
    public function changeOwnPassword(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password' => $password, 'must_change_password' => false, 'password_changed_at' => now()])->save();
            $this->audit->record('Users', AuditEvent::Security, 'Changed own password', $user->username, userId: $user->id);
        });
    }

    private function all(): Collection
    {
        $names = DB::table('users')->pluck('name', 'id');

        return DB::table('users')->orderBy('name')->get()->map(function (object $row) use ($names) {
            return (object) [
                'id' => $row->id,
                'name' => $row->name,
                'username' => $row->username,
                'role' => Role::from($row->role),
                'status' => UserStatus::from($row->status),
                'phone' => $row->phone,
                'email' => $row->email,
                'notes' => $row->notes,
                'must_change_password' => (bool) $row->must_change_password,
                'failed_attempts' => (int) $row->failed_attempts,
                'locked_at' => self::time($row->locked_at),
                'deactivated_at' => self::time($row->deactivated_at),
                'deactivated_by' => $row->deactivated_by ? $names[$row->deactivated_by] : null,
                'deactivation_reason' => $row->deactivation_reason,
                'created_at' => self::time($row->created_at),
                'created_by' => $row->created_by ? $names[$row->created_by] : 'System setup',
                'last_login_at' => self::time($row->last_login_at),
                'last_login_device' => $row->last_login_device,
                'password_changed_at' => self::time($row->password_changed_at),
                'is_current' => $row->id === auth()->id(),
                'initials' => collect(explode(' ', $row->name))->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode(''),
            ];
        })->values();
    }

    /**
     * A database timestamp as the views expect it: "2026-12-07 07:45".
     */
    public static function time(?string $value): ?string
    {
        return $value === null ? null : substr($value, 0, 16);
    }
}

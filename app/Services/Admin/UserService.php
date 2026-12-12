<?php

namespace App\Services\Admin;

use App\Enums\Role;
use App\Enums\SignInResult;
use App\Enums\UserStatus;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * System Administration > Users: staff accounts, their roles, sign-in
 * history and the activity each one recorded (from the audit trail).
 *
 * Frontend-first: every method returns sample data shaped like future
 * Eloquent results. In the backend phase, replace the private *Rows()
 * methods with queries (users, login_attempts, audit_logs) and keep the
 * public method names and shapes, so the views do not change.
 */
class UserService
{
    /**
     * The signed-in user in the sample data (the demo owner in the top bar).
     * Phase 2: auth()->id().
     */
    public const CURRENT_USER_ID = 1;

    /** Failed sign-ins in a row before an account is locked. */
    public const MAX_FAILED_ATTEMPTS = 5;

    /** Minimum length of a password or temporary password. */
    public const MIN_PASSWORD_LENGTH = 8;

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
        $user->activity = SampleData::collect($this->activityRows()[$id] ?? []);
        $user->sign_ins = SampleData::collect($this->signInRows()[$id] ?? []);
        $user->transactions_month = $user->activity
            ->filter(fn ($row) => Carbon::parse($row->at)->isSameMonth($today))->count();
        $user->sign_ins_30d = $user->sign_ins
            ->filter(fn ($row) => $row->result === SignInResult::Success && Carbon::parse($row->at)->gte($today->copy()->subDays(30)))->count();
        $user->failed_7d = $user->sign_ins
            ->filter(fn ($row) => $row->result !== SignInResult::Success && Carbon::parse($row->at)->gte($today->copy()->subDays(7)))->count();

        return $user;
    }

    /**
     * Checks a sign-in attempt. Frontend-first: any password works for an active
     * sample user (owner, maricel, ana.reyes…); an unknown username is refused, and
     * a locked (joel) or deactivated (liza) account is refused with its reason.
     * Phase 2: Auth::attempt() with the hashed password, count failed attempts and
     * lock the account at MAX_FAILED_ATTEMPTS, and record the attempt.
     */
    public function signIn(string $username, string $password): SignInResult
    {
        $user = $this->all()->first(fn ($user) => mb_strtolower($user->username) === mb_strtolower(trim($username)));

        return match (true) {
            $user === null => SignInResult::WrongPassword,
            $user->status === UserStatus::Locked => SignInResult::Locked,
            ! $user->status->canSignIn() => SignInResult::Blocked,
            default => SignInResult::Success,
        };
    }

    /**
     * Usernames already taken, except the given user's own.
     *
     * @return array<int, string>
     */
    public function usernames(?int $except = null): array
    {
        return $this->all()->reject(fn ($user) => $user->id === $except)->pluck('username')->all();
    }

    /**
     * Active owners. The last one cannot be deactivated or lose the Owner role,
     * or nobody could manage users any more.
     */
    public function activeOwners(): Collection
    {
        return $this->all()->filter(fn ($user) => $user->role === Role::Owner && $user->status === UserStatus::Active)->values();
    }

    private function all(): Collection
    {
        return SampleData::collect($this->userRows())
            ->map(function (object $user) {
                $user->is_current = $user->id === self::CURRENT_USER_ID;
                $user->initials = collect(explode(' ', $user->name))->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('');

                return $user;
            })
            ->sortBy('name')
            ->values();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function userRows(): array
    {
        $base = [
            'email' => null, 'notes' => null, 'must_change_password' => false, 'failed_attempts' => 0,
            'locked_at' => null, 'deactivated_at' => null, 'deactivated_by' => null, 'deactivation_reason' => null,
            'created_by' => 'Store Owner',
        ];

        return array_map(fn (array $row) => $row + $base, [
            [
                'id' => 1, 'name' => config('okaynauto.demo_user.name'), 'username' => 'owner', 'role' => Role::Owner,
                'status' => UserStatus::Active, 'phone' => '0917-555-0100', 'email' => 'owner@fjpautosupply.ph',
                'created_at' => '2026-06-01 09:00', 'created_by' => 'System setup',
                'last_login_at' => '2026-12-07 07:45', 'last_login_device' => 'Back office PC',
                'password_changed_at' => '2026-09-15 18:20',
            ],
            [
                'id' => 2, 'name' => 'Maricel Dela Cruz', 'username' => 'maricel', 'role' => Role::Cashier,
                'status' => UserStatus::Active, 'phone' => '0918-555-0121',
                'created_at' => '2026-06-03 10:15', 'last_login_at' => '2026-12-07 08:02', 'last_login_device' => 'Front counter PC',
                'password_changed_at' => '2026-06-03 10:40', 'notes' => 'Opening cashier, Mon–Sat.',
            ],
            [
                'id' => 3, 'name' => 'Joel Bautista', 'username' => 'joel', 'role' => Role::Cashier,
                'status' => UserStatus::Locked, 'phone' => '0927-555-0177',
                'created_at' => '2026-07-14 13:30', 'last_login_at' => '2026-12-05 08:10', 'last_login_device' => 'Front counter PC',
                'password_changed_at' => '2026-07-14 14:02', 'failed_attempts' => 5, 'locked_at' => '2026-12-06 17:42',
            ],
            [
                'id' => 4, 'name' => 'Ana Reyes', 'username' => 'ana.reyes', 'role' => Role::InventoryBilling,
                'status' => UserStatus::Active, 'phone' => '0919-555-0148', 'email' => 'ana.reyes@fjpautosupply.ph',
                'created_at' => '2026-06-03 10:30', 'last_login_at' => '2026-12-07 08:30', 'last_login_device' => 'Back office PC',
                'password_changed_at' => '2026-11-02 08:05', 'notes' => 'Handles deliveries, stock counts and monthly SOAs.',
            ],
            [
                'id' => 5, 'name' => 'Ramil Ocampo', 'username' => 'ramil', 'role' => Role::InventoryBilling,
                'status' => UserStatus::Active, 'phone' => '0995-555-0163',
                'created_at' => '2026-12-05 16:20', 'last_login_at' => null, 'last_login_device' => null,
                'password_changed_at' => null, 'must_change_password' => true, 'notes' => 'New stock clerk, starts Dec 8.',
            ],
            [
                'id' => 6, 'name' => 'Liza Mendoza', 'username' => 'liza', 'role' => Role::Cashier,
                'status' => UserStatus::Inactive, 'phone' => '0916-555-0190',
                'created_at' => '2026-06-10 09:00', 'last_login_at' => '2026-10-31 17:05', 'last_login_device' => 'Front counter PC',
                'password_changed_at' => '2026-06-10 09:25',
                'deactivated_at' => '2026-10-31 18:00', 'deactivated_by' => 'Store Owner', 'deactivation_reason' => 'Resigned. Last working day Oct 31, 2026.',
            ],
            [
                'id' => 7, 'name' => 'Paolo Garcia', 'username' => 'paolo', 'role' => Role::Cashier,
                'status' => UserStatus::Active, 'phone' => '0945-555-0112',
                'created_at' => '2026-09-01 08:00', 'last_login_at' => '2026-12-06 13:01', 'last_login_device' => 'Front counter PC',
                'password_changed_at' => '2026-09-01 08:12', 'notes' => 'Afternoon cashier.',
            ],
        ]);
    }

    /**
     * Audit trail entries recorded by each user, newest first.
     * "status" is the state of the record now, "variant" its badge colour.
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function activityRows(): array
    {
        return [
            1 => [
                ['at' => '2026-12-07 10:15', 'module' => 'Purchasing', 'action' => 'Created purchase order', 'reference' => 'PO-0062', 'amount' => 7000.00, 'status' => 'Awaiting delivery', 'variant' => 'info'],
                ['at' => '2026-12-07 09:58', 'module' => 'Sales', 'action' => 'Approved discount', 'reference' => 'SR-0163', 'amount' => 5.00, 'status' => 'Approved', 'variant' => 'success'],
                ['at' => '2026-12-07 08:25', 'module' => 'Inventory', 'action' => 'Stock adjustment', 'reference' => 'ADJ-0009', 'amount' => null, 'status' => 'Completed', 'variant' => 'success'],
                ['at' => '2026-12-06 17:10', 'module' => 'Inventory', 'action' => 'Stock adjustment', 'reference' => 'ADJ-0008', 'amount' => null, 'status' => 'Completed', 'variant' => 'success'],
                ['at' => '2026-12-06 16:12', 'module' => 'Sales', 'action' => 'Rejected sale cancellation', 'reference' => 'SR-0146', 'amount' => 720.00, 'status' => 'Rejected', 'variant' => 'danger'],
                ['at' => '2026-12-05 16:20', 'module' => 'Administration', 'action' => 'Created user account', 'reference' => 'ramil', 'amount' => null, 'status' => 'Completed', 'variant' => 'success'],
                ['at' => '2026-12-05 08:25', 'module' => 'Sales', 'action' => 'Approved sale cancellation', 'reference' => 'SR-0152', 'amount' => 345.00, 'status' => 'Cancelled', 'variant' => 'secondary'],
                ['at' => '2026-12-04 11:30', 'module' => 'Suppliers', 'action' => 'Voided supplier payment', 'reference' => 'PAY-0039', 'amount' => 5000.00, 'status' => 'Voided', 'variant' => 'secondary'],
                ['at' => '2026-12-03 15:05', 'module' => 'Suppliers', 'action' => 'Recorded supplier payment', 'reference' => 'PAY-0040', 'amount' => 5000.00, 'status' => 'Completed', 'variant' => 'success'],
                ['at' => '2026-12-03 10:40', 'module' => 'Purchasing', 'action' => 'Cancelled purchase order', 'reference' => 'PO-0059', 'amount' => 5568.00, 'status' => 'Cancelled', 'variant' => 'secondary'],
                ['at' => '2026-12-01 10:20', 'module' => 'Billing', 'action' => 'Recorded customer payment', 'reference' => 'OR-0048', 'amount' => 4000.00, 'status' => 'Partial payment', 'variant' => 'info'],
                ['at' => '2026-11-30 19:00', 'module' => 'Administration', 'action' => 'Ran manual backup', 'reference' => 'backup-20261130-1900.dump', 'amount' => null, 'status' => 'Failed: disk full', 'variant' => 'danger'],
            ],
            2 => [
                ['at' => '2026-12-07 15:20', 'module' => 'Sales', 'action' => 'Cash sale', 'reference' => 'SR-0167', 'amount' => 1315.00, 'status' => 'Pending items', 'variant' => 'warning'],
                ['at' => '2026-12-07 14:05', 'module' => 'Sales', 'action' => 'Credit sale', 'reference' => 'SR-0166', 'amount' => 2700.00, 'status' => 'Charged to account', 'variant' => 'info'],
                ['at' => '2026-12-07 13:30', 'module' => 'Sales', 'action' => 'Exchange', 'reference' => 'RT-0013', 'amount' => 0.00, 'status' => 'Completed', 'variant' => 'success'],
                ['at' => '2026-12-07 12:05', 'module' => 'Sales', 'action' => 'Cancellation request', 'reference' => 'SR-0165', 'amount' => 420.00, 'status' => 'Waiting for owner approval', 'variant' => 'warning'],
                ['at' => '2026-12-07 09:58', 'module' => 'Sales', 'action' => 'Credit sale with discount', 'reference' => 'SR-0163', 'amount' => 760.00, 'status' => 'Discount approved by owner', 'variant' => 'info'],
                ['at' => '2026-12-06 16:20', 'module' => 'Sales', 'action' => 'Return', 'reference' => 'RT-0012', 'amount' => -360.00, 'status' => 'Refunded', 'variant' => 'info'],
                ['at' => '2026-12-06 16:05', 'module' => 'Sales', 'action' => 'Cancellation request', 'reference' => 'SR-0146', 'amount' => 720.00, 'status' => 'Rejected by owner', 'variant' => 'danger'],
            ],
            3 => [
                ['at' => '2026-12-05 10:45', 'module' => 'Sales', 'action' => 'Cash sale', 'reference' => 'SR-0154', 'amount' => 5000.00, 'status' => 'Pending items', 'variant' => 'warning'],
                ['at' => '2026-12-05 08:22', 'module' => 'Sales', 'action' => 'Cancellation request', 'reference' => 'SR-0152', 'amount' => 345.00, 'status' => 'Cancelled by owner', 'variant' => 'secondary'],
                ['at' => '2026-12-05 08:20', 'module' => 'Sales', 'action' => 'Cash sale', 'reference' => 'SR-0152', 'amount' => 345.00, 'status' => 'Cancelled', 'variant' => 'secondary'],
            ],
            4 => [
                ['at' => '2026-12-07 08:40', 'module' => 'Inventory', 'action' => 'Started physical count', 'reference' => 'PC-0013', 'amount' => null, 'status' => 'In progress', 'variant' => 'info'],
                ['at' => '2026-12-06 11:35', 'module' => 'Inventory', 'action' => 'Updated product cost', 'reference' => 'FLT-OIL-01', 'amount' => null, 'status' => 'Price now ₱235.00', 'variant' => 'info'],
                ['at' => '2026-12-06 11:30', 'module' => 'Purchasing', 'action' => 'Received delivery', 'reference' => 'DR-0031', 'amount' => 18960.00, 'status' => 'Accepted', 'variant' => 'success'],
                ['at' => '2026-12-05 14:40', 'module' => 'Billing', 'action' => 'Recorded customer payment', 'reference' => 'OR-0052', 'amount' => 5000.00, 'status' => 'Paid ahead', 'variant' => 'success'],
                ['at' => '2026-12-05 14:10', 'module' => 'Purchasing', 'action' => 'Received delivery', 'reference' => 'DR-0030', 'amount' => 6000.00, 'status' => '1 rejected', 'variant' => 'warning'],
                ['at' => '2026-12-04 16:00', 'module' => 'Purchasing', 'action' => 'Returned to supplier', 'reference' => 'SRN-0004', 'amount' => 998.00, 'status' => 'Awaiting replacement', 'variant' => 'warning'],
                ['at' => '2026-12-04 10:05', 'module' => 'Billing', 'action' => 'Printed SOA', 'reference' => 'SOA-002-20261130', 'amount' => null, 'status' => 'For hand-over', 'variant' => 'info'],
                ['at' => '2026-12-01 08:45', 'module' => 'Billing', 'action' => 'Prepared month-end SOAs', 'reference' => 'November 2026', 'amount' => null, 'status' => 'Completed', 'variant' => 'success'],
            ],
            6 => [
                ['at' => '2026-10-25 16:30', 'module' => 'Sales', 'action' => 'Credit sale', 'reference' => 'SR-0118', 'amount' => 14200.00, 'status' => 'Charged to account', 'variant' => 'info'],
                ['at' => '2026-10-15 11:05', 'module' => 'Sales', 'action' => 'Credit sale with discount', 'reference' => 'SR-0102', 'amount' => 5200.00, 'status' => 'Charged to account', 'variant' => 'info'],
            ],
            7 => [
                ['at' => '2026-12-06 15:40', 'module' => 'Sales', 'action' => 'Cash sale', 'reference' => 'SR-0161', 'amount' => 4290.00, 'status' => 'Completed', 'variant' => 'success'],
                ['at' => '2026-12-06 13:20', 'module' => 'Sales', 'action' => 'Reprinted receipt', 'reference' => 'SR-0159', 'amount' => null, 'status' => 'Printer error', 'variant' => 'danger'],
                ['at' => '2026-12-06 13:05', 'module' => 'Sales', 'action' => 'Cash sale', 'reference' => 'SR-0159', 'amount' => 1200.00, 'status' => 'Completed', 'variant' => 'success'],
            ],
        ];
    }

    /**
     * Sign-in attempts per user, newest first.
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function signInRows(): array
    {
        $front = 'Front counter PC';
        $back = 'Back office PC';

        return [
            1 => [
                ['at' => '2026-12-07 07:45', 'result' => SignInResult::Success, 'device' => $back, 'ip' => '192.168.1.20'],
                ['at' => '2026-12-06 07:50', 'result' => SignInResult::Success, 'device' => $back, 'ip' => '192.168.1.20'],
                ['at' => '2026-12-05 07:59', 'result' => SignInResult::Success, 'device' => $back, 'ip' => '192.168.1.20'],
                ['at' => '2026-12-05 07:58', 'result' => SignInResult::WrongPassword, 'device' => $back, 'ip' => '192.168.1.20'],
            ],
            2 => [
                ['at' => '2026-12-07 08:02', 'result' => SignInResult::Success, 'device' => $front, 'ip' => '192.168.1.11'],
                ['at' => '2026-12-06 08:05', 'result' => SignInResult::Success, 'device' => $front, 'ip' => '192.168.1.11'],
                ['at' => '2026-12-05 08:01', 'result' => SignInResult::Success, 'device' => $front, 'ip' => '192.168.1.11'],
            ],
            3 => [
                ['at' => '2026-12-06 17:44', 'result' => SignInResult::Locked, 'device' => $front, 'ip' => '192.168.1.11'],
                ['at' => '2026-12-06 17:42', 'result' => SignInResult::WrongPassword, 'device' => $front, 'ip' => '192.168.1.11'],
                ['at' => '2026-12-06 17:41', 'result' => SignInResult::WrongPassword, 'device' => $front, 'ip' => '192.168.1.11'],
                ['at' => '2026-12-06 17:40', 'result' => SignInResult::WrongPassword, 'device' => $front, 'ip' => '192.168.1.11'],
                ['at' => '2026-12-06 17:39', 'result' => SignInResult::WrongPassword, 'device' => $front, 'ip' => '192.168.1.11'],
                ['at' => '2026-12-06 17:38', 'result' => SignInResult::WrongPassword, 'device' => $front, 'ip' => '192.168.1.11'],
                ['at' => '2026-12-05 08:10', 'result' => SignInResult::Success, 'device' => $front, 'ip' => '192.168.1.11'],
            ],
            4 => [
                ['at' => '2026-12-07 08:30', 'result' => SignInResult::Success, 'device' => $back, 'ip' => '192.168.1.20'],
                ['at' => '2026-12-06 08:20', 'result' => SignInResult::Success, 'device' => $back, 'ip' => '192.168.1.20'],
            ],
            6 => [
                ['at' => '2026-11-03 08:04', 'result' => SignInResult::Blocked, 'device' => $front, 'ip' => '192.168.1.11'],
                ['at' => '2026-10-31 17:05', 'result' => SignInResult::Success, 'device' => $front, 'ip' => '192.168.1.11'],
            ],
            7 => [
                ['at' => '2026-12-06 13:01', 'result' => SignInResult::Success, 'device' => $front, 'ip' => '192.168.1.11'],
            ],
        ];
    }
}

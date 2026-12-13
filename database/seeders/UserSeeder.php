<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\SignInResult;
use App\Enums\UserStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The sample staff accounts and their sign-in history (Dec 2026).
 * Every sample account has the password DatabaseSeeder::SAMPLE_PASSWORD.
 * Not for the store install: there, the owner account is created on install.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make(DatabaseSeeder::SAMPLE_PASSWORD);
        $base = [
            'email' => null, 'notes' => null, 'must_change_password' => false, 'failed_attempts' => 0,
            'locked_at' => null, 'deactivated_at' => null, 'deactivated_by' => null, 'deactivation_reason' => null,
            'created_by' => 1, 'password' => $password,
        ];

        $users = [
            [
                'id' => 1, 'name' => 'Store Owner', 'username' => 'owner', 'role' => Role::Owner,
                'status' => UserStatus::Active, 'phone' => '0917-555-0100', 'email' => 'owner@fjpautosupply.ph',
                'created_at' => '2026-06-01 09:00', 'created_by' => null,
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
                'deactivated_at' => '2026-10-31 18:00', 'deactivated_by' => 1, 'deactivation_reason' => 'Resigned. Last working day Oct 31, 2026.',
            ],
            [
                'id' => 7, 'name' => 'Paolo Garcia', 'username' => 'paolo', 'role' => Role::Cashier,
                'status' => UserStatus::Active, 'phone' => '0945-555-0112',
                'created_at' => '2026-09-01 08:00', 'last_login_at' => '2026-12-06 13:01', 'last_login_device' => 'Front counter PC',
                'password_changed_at' => '2026-09-01 08:12', 'notes' => 'Afternoon cashier.',
            ],
        ];

        foreach ($users as $user) {
            $row = $user + $base;
            $row['role'] = $row['role']->value;
            $row['status'] = $row['status']->value;
            $row['updated_at'] = $row['created_at'];
            DB::table('users')->insert($row);
        }
        DatabaseSeeder::syncIdSequence('users');

        $front = ['device' => 'Front counter PC', 'ip' => '192.168.1.11'];
        $back = ['device' => 'Back office PC', 'ip' => '192.168.1.20'];
        $attempts = [
            1 => [
                ['2026-12-07 07:45', SignInResult::Success, $back], ['2026-12-06 07:50', SignInResult::Success, $back],
                ['2026-12-05 07:59', SignInResult::Success, $back], ['2026-12-05 07:58', SignInResult::WrongPassword, $back],
            ],
            2 => [
                ['2026-12-07 08:02', SignInResult::Success, $front], ['2026-12-06 08:05', SignInResult::Success, $front],
                ['2026-12-05 08:01', SignInResult::Success, $front],
            ],
            3 => [
                ['2026-12-06 17:44', SignInResult::Locked, $front], ['2026-12-06 17:42', SignInResult::WrongPassword, $front],
                ['2026-12-06 17:41', SignInResult::WrongPassword, $front], ['2026-12-06 17:40', SignInResult::WrongPassword, $front],
                ['2026-12-06 17:39', SignInResult::WrongPassword, $front], ['2026-12-06 17:38', SignInResult::WrongPassword, $front],
                ['2026-12-05 08:10', SignInResult::Success, $front],
            ],
            4 => [['2026-12-07 08:30', SignInResult::Success, $back], ['2026-12-06 08:20', SignInResult::Success, $back]],
            6 => [['2026-11-03 08:04', SignInResult::Blocked, $front], ['2026-10-31 17:05', SignInResult::Success, $front]],
            7 => [['2026-12-06 13:01', SignInResult::Success, $front]],
        ];
        $usernames = array_column($users, 'username', 'id');

        foreach ($attempts as $userId => $rows) {
            foreach (array_reverse($rows) as [$at, $result, $where]) {
                DB::table('sign_in_attempts')->insert([
                    'user_id' => $userId, 'username' => $usernames[$userId], 'result' => $result->value, 'at' => $at,
                ] + $where);
            }
        }
    }
}

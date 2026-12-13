<?php

namespace Database\Seeders;

use App\Services\Admin\SettingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Every Settings section at its starting values (SettingService::defaults(),
 * from config/okaynauto.php), with when the sample owner last saved it.
 */
class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $saved = [
            'store' => ['2026-06-01 09:00', null], 'receipts' => ['2026-09-01 08:10', 1],
            'pricing' => ['2026-07-15 17:40', 1], 'billing' => ['2026-06-01 09:00', null],
            'inventory' => ['2026-08-03 10:25', 1], 'security' => ['2026-11-30 18:30', 1],
        ];

        foreach (SettingService::defaults() as $section => $values) {
            DB::table('settings')->insert([
                'section' => $section,
                'values' => json_encode($values),
                'updated_at' => $saved[$section][0],
                'updated_by' => $saved[$section][1],
            ]);
        }
    }
}

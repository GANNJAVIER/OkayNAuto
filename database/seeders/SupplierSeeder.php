<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The ten sample suppliers (fictional names), their agents and the price
 * quotes for products they have not delivered (or quoted again since). Their
 * invoices and payments stay sample rows in SupplierService until phase 2.
 */
class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        $suppliers = [
            [1, 'SUP-A', 'Northstar Lubricants Trading', 'net120', 'active', '0917-555-0142', 'orders@northstar-lube.example',
                '112 Rizal Ave., Brgy. San Roque, Antipolo City', '008-214-556-000', '2019-03-01', 'Agent visits every Tuesday and collects the checks that are due.', [
                    ['Ramon Dizon', 'Sales agent', '0917-555-0188', 'Ramon Dizon NLT', true],
                    ['Liza Cortez', 'Billing', '0918-555-0103', null, false],
                ]],
            [2, 'SUP-B', 'Bayview Auto Parts Distributor', 'net30', 'active', '(02) 8555-0164', 'sales@bayview-parts.example',
                '48 E. Rodriguez Jr. Ave., Quezon City', '004-781-302-000', '2017-08-15', 'Orders by Messenger before 3 PM are delivered the next day.', [
                    ['Jerome Santos', 'Sales agent', '0927-555-0119', 'Jerome Santos', true],
                ]],
            [3, 'SUP-C', 'Southpoint Motorworks Supply', 'net60', 'active', '0998-555-0137', null,
                'Km. 21 Ortigas Ave. Ext., Cainta, Rizal', '009-332-118-000', '2021-01-10', null, [
                    ['Aileen Ramos', 'Sales agent', '0998-555-0150', 'Aileen Ramos SMS', true],
                    ['Paolo Villanueva', 'Delivery coordinator', '0999-555-0171', null, false],
                ]],
            [4, 'SUP-D', 'Kalayaan Tire & Battery Center', 'net90', 'active', '0919-555-0126', 'kalayaan.tirebattery@mail.example',
                '7 Sumulong Hwy., Marikina City', '006-559-410-000', '2022-06-20', 'Batteries are delivered charged; check voltage on receiving.', [
                    ['Noel Bautista', 'Sales agent', '0919-555-0177', 'Noel Bautista', true],
                ]],
            [5, 'SUP-E', 'Rizal Hardware & General Merchandise', 'net30', 'inactive', '0916-555-0190', null,
                'P. Burgos St., Taytay, Rizal', null, '2018-11-05', 'Stopped carrying automotive items in October 2026.', []],
            [6, 'SUP-F', 'Metro East Filters & Parts Corp.', 'net60', 'active', '(02) 8555-0181', 'orders@metroeast-filters.example',
                '25 Marcos Hwy., Brgy. Mayamot, Antipolo City', '010-224-875-000', '2020-02-17', 'Filters and spark plugs; free delivery above ₱10,000.', [
                    ['Grace Mendoza', 'Sales agent', '0917-555-0164', 'Grace Mendoza MEF', true],
                ]],
            [7, 'SUP-G', 'Sierra Madre Coolants and Chemicals', 'net30', 'active', '0995-555-0132', null,
                'Ortigas Ext., Brgy. Dolores, Taytay, Rizal', '011-406-229-000', '2023-04-03', null, [
                    ['Rodel Aquino', 'Sales agent', '0995-555-0145', 'Rodel Aquino', true],
                ]],
            [8, 'SUP-H', 'Pasig River Brake & Clutch Supply', 'net90', 'active', '(02) 8555-0127', 'sales@pasigriver-brake.example',
                '310 C. Raymundo Ave., Pasig City', '007-883-641-000', '2016-09-12', 'Brake pads and shoes; returns within 7 days with the box.', [
                    ['Marites Lim', 'Sales agent', '0918-555-0136', 'Marites Lim', true],
                    ['Arnel Garcia', 'Billing', '0918-555-0158', null, false],
                ]],
            [9, 'SUP-I', 'Bulacan Lighting & Electrical Trading', 'net30', 'active', '0926-555-0173', null,
                'McArthur Hwy., Malolos, Bulacan', '012-518-093-000', '2024-01-08', 'Bulbs and wiring; delivers on Mondays and Thursdays.', [
                    ['Dennis Pascual', 'Sales agent', '0926-555-0186', 'Dennis Pascual', true],
                ]],
            [10, 'SUP-J', 'Laguna Lakeside Lubes and Batteries', 'net120', 'active', '0917-555-0195', 'orders@lakeside-lubes.example',
                'National Hwy., Calamba, Laguna', '013-662-417-000', '2019-07-22', 'Agent collects checks on the last Friday of the month.', [
                    ['Jonalyn Reyes', 'Sales agent', '0917-555-0109', 'Jonalyn Reyes LLB', true],
                ]],
        ];

        foreach ($suppliers as [$id, $code, $name, $term, $status, $phone, $email, $address, $tin, $since, $notes, $agents]) {
            DB::table('suppliers')->insert([
                'id' => $id, 'code' => $code, 'name' => $name, 'payment_term' => $term, 'status' => $status, 'phone' => $phone,
                'email' => $email, 'address' => $address, 'tin' => $tin, 'since' => $since, 'notes' => $notes,
                'created_by' => 1, 'updated_by' => 1, 'created_at' => $since.' 09:00', 'updated_at' => $since.' 09:00',
            ]);
            foreach ($agents as $i => [$agent, $role, $agentPhone, $messenger, $primary]) {
                DB::table('supplier_agents')->insert([
                    'supplier_id' => $id, 'name' => $agent, 'role' => $role, 'phone' => $agentPhone,
                    'messenger' => $messenger, 'is_primary' => $primary, 'position' => $i,
                ]);
            }
        }
        DatabaseSeeder::syncIdSequence('suppliers');

        // [supplier, product, cost, quoted on]
        foreach ([[1, 1, 232.00, '2026-12-02'], [2, 8, 280.00, '2026-12-06'], [3, 9, 600.00, '2026-11-26'], [5, 8, 255.00, '2026-07-18'],
            [6, 6, 285.00, '2026-11-20'], [6, 7, 410.00, '2026-11-20'], [7, 9, 595.00, '2026-12-01'],
            [8, 4, 1020.00, '2026-11-28'], [10, 1, 236.00, '2026-11-30'], [10, 5, 3350.00, '2026-11-30']] as [$supplier, $product, $cost, $on]) {
            DB::table('supplier_products')->insert([
                'supplier_id' => $supplier, 'product_id' => $product, 'quoted_cost' => $cost, 'quoted_on' => $on, 'updated_by' => 1, 'updated_at' => $on.' 09:00',
            ]);
        }
    }
}

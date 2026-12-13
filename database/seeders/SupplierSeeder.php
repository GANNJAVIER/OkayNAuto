<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The five sample suppliers (fictional names), their agents and the price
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
        foreach ([[1, 1, 232.00, '2026-12-02'], [2, 8, 280.00, '2026-12-06'], [3, 9, 600.00, '2026-11-26'], [5, 8, 255.00, '2026-07-18']] as [$supplier, $product, $cost, $on]) {
            DB::table('supplier_products')->insert([
                'supplier_id' => $supplier, 'product_id' => $product, 'quoted_cost' => $cost, 'quoted_on' => $on, 'updated_by' => 1, 'updated_at' => $on.' 09:00',
            ]);
        }
    }
}

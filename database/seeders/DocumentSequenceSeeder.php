<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The last number used for each document in the sample records, so the next
 * one continues from there (the next sale is SR-0168).
 */
class DocumentSequenceSeeder extends Seeder
{
    public function run(): void
    {
        $last = ['SR' => 167, 'RT' => 13, 'PO' => 62, 'DR' => 31, 'SRN' => 4, 'ADJ' => 9, 'PC' => 13, 'OR' => 52, 'PAY' => 41];

        foreach ($last as $prefix => $number) {
            DB::table('document_sequences')->insert(['prefix' => $prefix, 'last_number' => $number]);
        }
    }
}

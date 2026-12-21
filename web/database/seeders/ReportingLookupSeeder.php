<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReportingLookupSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            'districts' => [
                'Ampara', 'Anuradhapura', 'Badulla', 'Batticaloa',
                'Colombo', 'Galle', 'Gampaha', 'Hambantota', 'Jaffna',
                'Kalutara', 'Kandy', 'Kegalle', 'Kilinochchi',
                'Kurunegala', 'Mannar', 'Matale', 'Matara', 'Monaragala',
                'Mullaitivu', 'Nuwara Eliya', 'Polonnaruwa', 'Puttalam',
                'Ratnapura', 'Trincomalee', 'Vavuniya',
            ],
            'disaster_categories' => [
                'Flood', 'Landslide', 'Fire', 'Storm', 'Industrial Accident',
                'Road Accident', 'Tsunami', 'Drought', 'Earthquake', 'Lightning',
            ],
        ];

        DB::transaction(function () use ($data) {
            foreach ($data as $table => $names) {
                foreach ($names as $name) {
                    if (!DB::table($table)->where('name', $name)->exists()) {
                        DB::table($table)->insert(['name' => $name]);
                    }
                }
            }
        });

        foreach (array_keys($data) as $table) {
            $count = DB::table($table)->count();
            $this->command?->info("$table = $count");
        }
    }
}
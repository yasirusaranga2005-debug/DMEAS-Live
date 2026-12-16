<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // Permissions use the code. The dashboard displays the name.
        $roles = [
            'civilian' => 'Civilian',
            'officer' => 'Government Officer',
            'responder' => 'Emergency Responder',
            'admin' => 'Administrator',
        ];

        // Keep the four roles consistent if any insert fails.
        DB::transaction(function () use ($roles): void {
            foreach ($roles as $code => $name) {
                $existing = DB::table('roles')->where('code', $code)->first();

                if ($existing === null) {
                    DB::table('roles')->insert([
                        'code' => $code,
                        'name' => $name,
                    ]);
                } elseif ($existing->code !== $code || $existing->name !== $name) {
                    // Preserve existing records and flag a mismatch for review.
                    throw new RuntimeException("Check the existing role for code '{$code}'.");
                }
            }
        });

        // Read the saved rows so the terminal shows the actual database IDs.
        $savedRoles = DB::table('roles')->orderBy('id')->get(['id', 'code', 'name']);
        $rows = [];

        foreach ($savedRoles as $role) {
            $rows[] = [$role->id, $role->code, $role->name];
        }

        $this->command?->table(['ID', 'Code', 'Name'], $rows);
    }
}

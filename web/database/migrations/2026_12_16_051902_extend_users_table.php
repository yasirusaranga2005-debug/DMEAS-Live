<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('roles')) {
            throw new RuntimeException('Run the users and roles migrations first.');
        }

        // This initial schema expects an empty users table. Never guess a user's role.
        if (DB::table('users')->exists()) {
            throw new RuntimeException('Existing users found. Plan their role assignments before migrating.');
        }

        // On MySQL a failed schema change can leave individual columns in place.
        $addRole = ! Schema::hasColumn('users', 'role_id');
        $addPhone = ! Schema::hasColumn('users', 'phone');
        $addActive = ! Schema::hasColumn('users', 'active');

        Schema::table('users', function (Blueprint $table) use ($addRole, $addPhone, $addActive) {
            // Laravel's unique email index stays in place.
            $table->string('name', 120)->change();
            $table->string('email', 254)->change();
            $table->dateTime('created_at', 6)->change();
            $table->dateTime('updated_at', 6)->change();

            if ($addRole) {
                // Same unsigned BIGINT type as roles.id. Registration must set this.
                $table->foreignId('role_id');
            }

            if ($addPhone) {
                // Text preserves the leading zero or international prefix.
                $table->string('phone', 25)->nullable();
            }

            if ($addActive) {
                $table->boolean('active')->default(true);
            }
        });

        // Many users can share one role. A referenced role must remain in place.
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('role_id')
                ->references('id')->on('roles')
                ->restrictOnUpdate()
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->exists()) {
            throw new RuntimeException('Rollback stopped to preserve existing user data.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropColumn(['role_id', 'phone', 'active']);
            $table->string('name', 255)->change();
            $table->string('email', 255)->change();
            $table->timestamp('created_at')->nullable()->change();
            $table->timestamp('updated_at')->nullable()->change();
        });
    }
};

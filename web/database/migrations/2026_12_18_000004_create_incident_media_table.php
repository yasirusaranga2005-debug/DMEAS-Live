<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incident_media', function (Blueprint $table) {
            $table->id();

            $table->foreignId('incident_id')->constrained('incidents')
                ->restrictOnUpdate()->restrictOnDelete();

            $table->string('storage_key', 255)->unique();
            $table->string('mime_type', 100);
            $table->char('sha256', 64);
            $table->dateTime('created_at', 6);
        });
    }

    public function down(): void
    {
        if (DB::table('incident_media')->exists()) {
            throw new RuntimeException(
                'Rollback stopped to preserve evidence.'
            );
        }

        Schema::drop('incident_media');
    }
};
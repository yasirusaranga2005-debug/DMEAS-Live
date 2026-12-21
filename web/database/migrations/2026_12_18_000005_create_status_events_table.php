<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('incident_id')->constrained('incidents')
                ->restrictOnUpdate()->restrictOnDelete();

            $table->foreignId('actor_id')->constrained('users')
                ->restrictOnUpdate()->restrictOnDelete();

            $table->string('status', 40);
            $table->text('note')->nullable();
            $table->dateTime('recorded_at', 6);
            $table->unsignedInteger('sequence_no');

            $table->unique(['incident_id', 'sequence_no']);
        });
    }

    public function down(): void
    {
        if (DB::table('status_events')->exists()) {
            throw new RuntimeException(
                'Rollback stopped to preserve status history.'
            );
        }

        Schema::drop('status_events');
    }
};
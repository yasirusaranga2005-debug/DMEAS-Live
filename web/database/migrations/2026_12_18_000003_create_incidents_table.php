<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();

            $table->foreignId('reporter_id')->constrained('users')
                ->restrictOnUpdate()->restrictOnDelete();

            $table->foreignId('category_id')->constrained('disaster_categories')
                ->restrictOnUpdate()->restrictOnDelete();

            $table->foreignId('district_id')->constrained('districts')
                ->restrictOnUpdate()->restrictOnDelete();

            $table->string('title', 150);
            $table->text('description');
            $table->string('severity', 16);
            $table->string('landmark')->nullable();

            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);

            $table->dateTime('occurred_at', 6)->nullable();
            $table->dateTime('reported_at', 6);

            $table->index(['reporter_id', 'reported_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('incidents')->exists()) {
            throw new RuntimeException(
                'Rollback stopped to preserve incident history.'
            );
        }

        Schema::drop('incidents');
    }
};
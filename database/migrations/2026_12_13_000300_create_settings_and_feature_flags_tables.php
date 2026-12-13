<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §7.1: settings (key/value JSON) dan feature_flags (key, enabled, unit_id?).
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 150)->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('feature_flags', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50);
            $table->boolean('enabled');
            $table->unsignedBigInteger('unit_id')->nullable(); // FK ke units di Fase 1
            $table->timestamps();

            $table->unique(['key', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_flags');
        Schema::dropIfExists('settings');
    }
};

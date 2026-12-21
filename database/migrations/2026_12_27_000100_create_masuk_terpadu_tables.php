<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 12A (D-132, D-133): login terpadu.
 * - `kode_masuk`: kode email 6 digit (hanya hash), 10 menit, sekali pakai, maks 5 percobaan.
 * - `users.google_id` / `google_email`: akun Google yang ditautkan sendiri oleh pemilik akun (tanpa pendaftaran otomatis).
 * - `passkeys`: perangkat sidik jari/wajah (skema spatie/laravel-passkeys).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kode_masuk', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kode_hash');
            $table->timestamp('kedaluwarsa_pada');
            $table->timestamp('dipakai_pada')->nullable();
            $table->unsignedTinyInteger('percobaan')->default(0);
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'dipakai_pada']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id', 64)->nullable()->unique()->after('phone');
            $table->string('google_email')->nullable()->after('google_id');
        });

        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('authenticatable_id')->constrained('users', indexName: 'passkeys_authenticatable_fk')->cascadeOnDelete();
            $table->text('name');
            $table->text('credential_id');
            $table->json('data');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passkeys');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'google_email']);
        });
        Schema::dropIfExists('kode_masuk');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §7.1: yayasan (1 baris), units, dan pivot unit_user (cakupan unit per akun, D-015).
     */
    public function up(): void
    {
        Schema::create('yayasan', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 150)->nullable();
            $table->string('npwp', 30)->nullable();
            $table->string('nomor_sk', 100)->nullable();
            $table->string('alamat', 500)->nullable();
            $table->string('telepon', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('logo')->nullable();
            $table->json('pengaturan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 150);
            $table->string('jenjang', 20)->index();
            $table->string('npsn', 20)->nullable()->unique();
            $table->foreignId('kepala_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kurikulum', 100)->nullable();
            $table->string('alamat', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('unit_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['unit_id', 'user_id']);
        });

        Schema::table('feature_flags', function (Blueprint $table) {
            $table->foreign('unit_id')->references('id')->on('units')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('feature_flags', function (Blueprint $table) {
            $table->dropForeign(['unit_id']);
        });

        Schema::dropIfExists('unit_user');
        Schema::dropIfExists('units');
        Schema::dropIfExists('yayasan');
    }
};

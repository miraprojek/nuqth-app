<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12D-2 (D-185): alumni historis sejak Angkatan 1, riwayat tracer, dan akses Portal untuk peran alumni. */
    public function up(): void
    {
        Schema::table('alumni', function (Blueprint $table) {
            $table->string('no_induk', 30)->nullable()->index(); // NIS lama
            $table->char('jenis_kelamin', 1)->nullable();
            $table->unsignedSmallInteger('angkatan_ke')->nullable()->index(); // `angkatan` tetap = tahun lulus
            $table->string('nama_angkatan', 100)->nullable();
            $table->unsignedSmallInteger('tahun_masuk')->nullable();
            $table->json('jalur')->nullable(); // [pondok_tmi, formal]
            $table->string('alamat', 500)->nullable();
            $table->timestamp('dikonversi_pada')->nullable();
        });

        // Riwayat kegiatan (boleh lebih dari satu); `tracer_respon` tetap satu jawaban per tahun untuk indikator mutu.
        Schema::create('tracer_study', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alumni_id')->constrained('alumni');
            $table->string('kegiatan', 12);
            $table->string('instansi', 191);
            $table->string('bidang', 150)->nullable();
            $table->string('kota', 100)->nullable();
            $table->date('mulai');
            $table->date('selesai')->nullable();
            $table->string('sumber', 10)->default('admin'); // admin|portal
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['alumni_id', 'mulai']);
        });

        // PeranSeeder hanya memberi izin yang baru terdaftar; izin portal sudah lama ada, jadi peran alumni diberi di sini.
        $peran = DB::table('roles')->where('name', 'alumni')->where('guard_name', 'web')->value('id');

        if ($peran !== null) {
            foreach (DB::table('permissions')->where('guard_name', 'web')->whereIn('name', ['portal.akses', 'portal.profil'])->pluck('id') as $izin) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $izin, 'role_id' => $peran]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tracer_study');
        Schema::table('alumni', function (Blueprint $table) {
            $table->dropColumn(['no_induk', 'jenis_kelamin', 'angkatan_ke', 'nama_angkatan', 'tahun_masuk', 'jalur', 'alamat', 'dikonversi_pada']);
        });
    }
};

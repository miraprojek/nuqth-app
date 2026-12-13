<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §7.2: pegawai, santri, wali, santri_wali, plus ruang (minimal, D-027).
     * NIK & rekening dienkripsi (cast `encrypted`); `nik_hash` = HMAC untuk unik/cari (D-023).
     */
    public function up(): void
    {
        Schema::create('ruang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = dipakai bersama semua unit
            $table->string('kode', 20)->unique();
            $table->string('nama', 100);
            $table->unsignedSmallInteger('kapasitas')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pegawai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            $table->foreignId('unit_id')->nullable()->constrained(); // unit utama (null = yayasan/lintas unit)
            $table->string('niy', 30)->nullable()->unique();
            $table->string('nuptk', 16)->nullable()->unique();
            $table->string('jenis', 10); // ustadz|tendik
            $table->string('status_kepegawaian', 20); // tetap|tidak_tetap|honorer|pns
            $table->date('tmt')->nullable();
            $table->char('jk', 1)->nullable();
            $table->string('tempat_lahir', 100)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->string('pendidikan_terakhir', 20)->nullable();
            $table->string('alamat', 500)->nullable();
            $table->text('nik')->nullable();
            $table->char('nik_hash', 64)->nullable()->unique();
            $table->text('rekening')->nullable(); // encrypted:array {bank, nomor, atas_nama}
            $table->string('foto')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['jenis', 'is_aktif']);
        });

        Schema::create('santri', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // isi QR kartu santri
            $table->foreignId('user_id')->nullable()->unique()->constrained();
            $table->foreignId('unit_id')->constrained();
            $table->string('nis', 30);
            $table->string('nisn', 10)->nullable()->unique();
            $table->text('nik')->nullable();
            $table->char('nik_hash', 64)->nullable()->unique();
            $table->string('nama', 150);
            $table->string('nama_panggilan', 50)->nullable();
            $table->char('jk', 1);
            $table->string('tempat_lahir', 100)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->unsignedTinyInteger('anak_ke')->nullable();
            $table->string('alamat', 500)->nullable();
            $table->string('desa', 100)->nullable();
            $table->string('kecamatan', 100)->nullable();
            $table->string('kabupaten', 100)->nullable();
            $table->string('provinsi', 100)->nullable();
            $table->string('kode_pos', 5)->nullable();
            $table->string('asal_sekolah', 150)->nullable();
            $table->string('status', 20)->default('aktif');
            $table->date('tanggal_masuk')->nullable();
            $table->date('tanggal_keluar')->nullable();
            $table->unsignedBigInteger('kelas_id')->nullable(); // FK ditambah setelah tabel kelas dibuat
            $table->unsignedBigInteger('kamar_id')->nullable(); // FK di Fase 5 (D-027)
            $table->unsignedBigInteger('halaqah_id')->nullable(); // FK di Fase 5 (D-027)
            $table->unsignedTinyInteger('kode_unik_bayar');
            $table->text('catatan_kesehatan_terbatas')->nullable();
            $table->string('foto')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['unit_id', 'nis']);
            $table->index(['unit_id', 'status']);
            $table->index('nama');
        });

        Schema::create('wali', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained();
            $table->string('nama', 150);
            $table->string('hubungan', 10); // ayah|ibu|wali
            $table->string('phone', 20)->nullable()->index();
            $table->string('email', 150)->nullable();
            $table->text('nik')->nullable();
            $table->char('nik_hash', 64)->nullable()->unique();
            $table->string('pekerjaan', 100)->nullable();
            $table->string('pendidikan', 20)->nullable();
            $table->string('penghasilan_range', 30)->nullable();
            $table->string('alamat', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('nama');
        });

        Schema::create('santri_wali', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('wali_id')->constrained('wali');
            $table->string('hubungan', 10);
            $table->boolean('is_utama')->default(false);
            $table->boolean('boleh_terima_notif')->default(true);
            $table->timestamps();

            $table->unique(['santri_id', 'wali_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('santri_wali');
        Schema::dropIfExists('wali');
        Schema::dropIfExists('santri');
        Schema::dropIfExists('pegawai');
        Schema::dropIfExists('ruang');
    }
};

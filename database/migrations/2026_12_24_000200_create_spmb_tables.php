<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SPMB online (SPEC §6.2, Fase 10): gelombang & jalur, komponen tes berbobot, pendaftar (NIK terenkripsi + hash),
 * berkas di disk privat, nilai tes, dan tautan atur-sandi sekali pakai untuk akun hasil konversi daftar ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spmb_jalur', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 100);
            $table->text('deskripsi')->nullable();
            $table->json('dokumen_wajib')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('spmb_gelombang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units');
            $table->foreignId('tahun_ajaran_id')->nullable()->constrained('tahun_ajaran')->nullOnDelete();
            $table->string('nama', 100);
            $table->date('buka');
            $table->date('tutup');
            $table->date('pengumuman_pada')->nullable();
            $table->unsignedInteger('kuota')->nullable();
            $table->unsignedBigInteger('biaya_daftar')->default(0);
            $table->foreignId('tagihan_jenis_id')->nullable()->constrained('tagihan_jenis')->nullOnDelete();
            $table->unsignedBigInteger('biaya_daftar_ulang')->nullable();
            $table->text('keterangan')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_aktif', 'buka', 'tutup']);
        });

        Schema::create('spmb_gelombang_jalur', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spmb_gelombang_id')->constrained('spmb_gelombang')->cascadeOnDelete();
            $table->foreignId('spmb_jalur_id')->constrained('spmb_jalur')->cascadeOnDelete();
            $table->unsignedInteger('kuota')->nullable();
            $table->unique(['spmb_gelombang_id', 'spmb_jalur_id']);
        });

        Schema::create('spmb_komponen_tes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spmb_gelombang_id')->constrained('spmb_gelombang')->cascadeOnDelete();
            $table->string('kode', 30);
            $table->string('nama', 100);
            $table->unsignedTinyInteger('bobot');
            $table->unsignedTinyInteger('nilai_minimal')->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();
            $table->unique(['spmb_gelombang_id', 'kode']);
        });

        Schema::create('spmb_pendaftar', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('spmb_gelombang_id')->constrained('spmb_gelombang');
            $table->foreignId('spmb_jalur_id')->constrained('spmb_jalur');
            $table->foreignId('unit_id')->constrained('units');
            $table->string('status', 20)->default('baru');
            $table->string('nama', 150);
            $table->char('jk', 1);
            $table->string('tempat_lahir', 100)->nullable();
            $table->date('tanggal_lahir');
            $table->string('nisn', 10)->nullable();
            $table->text('nik')->nullable();
            $table->string('nik_hash', 64)->nullable()->index();
            $table->char('nik_akhir', 4)->nullable();
            $table->string('asal_sekolah', 150)->nullable();
            $table->string('alamat', 500)->nullable();
            $table->string('tipe_asrama', 12)->default('mukim');
            $table->string('wali_nama', 150);
            $table->string('wali_hubungan', 20);
            $table->string('wali_phone', 20);
            $table->string('wali_email', 150)->nullable();
            $table->text('catatan_pendaftar')->nullable();
            $table->decimal('nilai_akhir', 5, 2)->nullable();
            $table->unsignedInteger('peringkat')->nullable();
            $table->text('catatan_panitia')->nullable();
            $table->timestamp('diverifikasi_pada')->nullable();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('hasil_pada')->nullable();
            $table->timestamp('daftar_ulang_pada')->nullable();
            $table->foreignId('santri_id')->nullable()->constrained('santri')->nullOnDelete();
            $table->foreignId('wali_id')->nullable()->constrained('wali')->nullOnDelete();
            $table->foreignId('tagihan_id')->nullable()->constrained('tagihan')->nullOnDelete();
            $table->timestamp('setuju_pada')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['spmb_gelombang_id', 'status']);
            $table->index('status');
        });

        Schema::create('spmb_dokumen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spmb_pendaftar_id')->constrained('spmb_pendaftar')->cascadeOnDelete();
            $table->string('jenis', 30);
            $table->string('path', 255);
            $table->string('nama_asli', 191)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('ukuran')->default(0);
            $table->string('status', 12)->default('menunggu');
            $table->string('catatan', 255)->nullable();
            $table->foreignId('diperiksa_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diperiksa_pada')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['spmb_pendaftar_id', 'jenis']);
        });

        Schema::create('spmb_nilai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spmb_pendaftar_id')->constrained('spmb_pendaftar')->cascadeOnDelete();
            $table->foreignId('spmb_komponen_tes_id')->constrained('spmb_komponen_tes')->cascadeOnDelete();
            $table->decimal('nilai', 5, 2);
            $table->string('catatan', 255)->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['spmb_pendaftar_id', 'spmb_komponen_tes_id']);
        });

        Schema::create('tautan_sandi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('tujuan', 30)->default('spmb');
            $table->timestamp('kedaluwarsa_pada');
            $table->timestamp('dipakai_pada')->nullable();
            $table->timestamps();
        });

        Schema::table('galeri_pondok', function (Blueprint $table) {
            $table->foreign('spmb_jalur_id')->references('id')->on('spmb_jalur')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('galeri_pondok', function (Blueprint $table) {
            $table->dropForeign(['spmb_jalur_id']);
        });

        foreach (['tautan_sandi', 'spmb_nilai', 'spmb_dokumen', 'spmb_pendaftar', 'spmb_komponen_tes', 'spmb_gelombang_jalur', 'spmb_gelombang', 'spmb_jalur'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fase 4 — Penilaian & Rapor (SPEC §6.6, §7.3): komponen & bobot nilai per unit, pengaturan rapor per unit,
     * status penilaian per mapel-kelas (kunci setelah final), nilai, remedial, rapor, antrean cetak rapor, SKL.
     * Nilai = desimal 0–100 (2 angka di belakang koma); uang tetap integer (tidak ada uang di sini).
     */
    public function up(): void
    {
        Schema::create('komponen_nilai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->string('kode', 20);
            $table->string('nama', 60);
            $table->string('nama_arab', 60)->nullable();
            $table->unsignedTinyInteger('bobot'); // persen relatif; dinormalkan terhadap komponen yang berlaku
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->json('berlaku_untuk')->nullable(); // daftar kelompok mapel; null = semua mapel
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['unit_id', 'kode']);
        });

        Schema::create('pengaturan_rapor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->unique()->constrained();
            $table->string('template', 20)->default('nasional'); // nasional|diniyah
            $table->string('bahasa', 10)->default('indonesia'); // indonesia|arab|inggris
            $table->json('predikat'); // [{min, kode, label, label_arab}]
            $table->string('judul', 150)->nullable();
            $table->string('judul_arab', 150)->nullable();
            $table->string('jabatan_kepala', 60)->nullable();
            $table->date('tanggal_rapor')->nullable();
            $table->boolean('angka_arab')->default(false); // angka ٠١٢ pada rapor berbahasa Arab
            $table->boolean('tampilkan_peringkat')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('penilaian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mapel_kelas_id')->constrained('mapel_kelas');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->string('status', 10)->default('draft'); // draft|final
            $table->unsignedTinyInteger('kkm')->nullable(); // dibekukan saat final
            $table->json('bobot')->nullable(); // komponen & bobot yang dibekukan saat final
            $table->foreignId('difinalkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('difinalkan_pada')->nullable();
            $table->string('alasan_buka', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['mapel_kelas_id', 'semester']);
            $table->index(['tahun_ajaran_id', 'semester', 'status']);
        });

        Schema::create('nilai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('mapel_kelas_id')->constrained('mapel_kelas');
            $table->foreignId('komponen_nilai_id')->constrained('komponen_nilai');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->decimal('angka', 5, 2)->nullable(); // dikosongkan = null (baris & riwayat audit tetap)
            $table->string('deskripsi', 255)->nullable();
            $table->boolean('dikunci')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['santri_id', 'mapel_kelas_id', 'komponen_nilai_id', 'semester'], 'nilai_unik');
            $table->index(['mapel_kelas_id', 'semester']);
        });

        Schema::create('remedial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('mapel_kelas_id')->constrained('mapel_kelas');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->decimal('nilai_awal', 5, 2);
            $table->decimal('nilai_remedial', 5, 2);
            $table->decimal('nilai_akhir', 5, 2); // min(maks(awal, remedial), KKM) — D-056
            $table->date('tanggal');
            $table->string('catatan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['santri_id', 'mapel_kelas_id', 'semester']);
        });

        Schema::create('rapor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->string('template', 20);
            $table->string('status', 10)->default('draft'); // draft|final|terbit
            $table->string('nomor', 60)->nullable()->unique();
            $table->string('predikat_sikap', 20)->nullable();
            $table->text('sikap')->nullable();
            $table->text('catatan_wali_kelas')->nullable();
            $table->json('data')->nullable(); // potret nilai & kehadiran saat difinalkan (tidak berubah setelahnya)
            $table->string('pdf_path')->nullable();
            $table->foreignId('difinalkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('difinalkan_pada')->nullable();
            $table->foreignId('diterbitkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diterbitkan_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['santri_id', 'tahun_ajaran_id', 'semester']);
            $table->index(['kelas_id', 'semester', 'status']);
        });

        Schema::create('rapor_cetak', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->string('status', 10)->default('antre'); // antre|proses|selesai|gagal
            $table->unsignedSmallInteger('jumlah')->default(0);
            $table->unsignedInteger('durasi_ms')->nullable();
            $table->string('path')->nullable();
            $table->text('galat')->nullable();
            $table->dateTime('mulai_pada')->nullable();
            $table->dateTime('selesai_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['kelas_id', 'semester']);
        });

        Schema::create('skl', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->string('nomor', 60)->unique();
            $table->string('kode_verifikasi', 20)->unique();
            $table->date('tanggal_lulus');
            $table->decimal('rata_rata', 5, 2)->nullable();
            $table->json('data')->nullable(); // potret identitas & nilai saat terbit
            $table->string('status', 10)->default('terbit'); // terbit|dicabut
            $table->string('alasan_cabut', 255)->nullable();
            $table->dateTime('dicabut_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Satu SKL berlaku per santri (pola D-018).
            $table->unsignedBigInteger('aktif_santri_id')
                ->nullable()
                ->storedAs("CASE WHEN status = 'terbit' AND deleted_at IS NULL THEN santri_id ELSE NULL END");
            $table->unique('aktif_santri_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skl');
        Schema::dropIfExists('rapor_cetak');
        Schema::dropIfExists('rapor');
        Schema::dropIfExists('remedial');
        Schema::dropIfExists('nilai');
        Schema::dropIfExists('penilaian');
        Schema::dropIfExists('pengaturan_rapor');
        Schema::dropIfExists('komponen_nilai');
    }
};

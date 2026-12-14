<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 — UKS/Poskestren dan Kesiswaan (SPEC §6.7, §7.4): kunjungan UKS (prioritas: dijemput wali/dirujuk RS),
 * pemeriksaan berkala, imunisasi; jurnal 7 Kebiasaan Anak Indonesia Hebat; ekstrakurikuler (anggota,
 * presensi, nilai); Program Pondok Aman & Nyaman (survei rasa aman anonim, laporan perundungan anonim/rahasia).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Rincian kesehatan dienkripsi (SPEC §14): keluhan, tindakan, obat, catatan.
        Schema::create('uks_kunjungan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->dateTime('waktu_datang');
            $table->text('keluhan');
            $table->decimal('suhu', 4, 1)->nullable();
            $table->text('tindakan')->nullable();
            $table->text('obat')->nullable();
            $table->string('kondisi_pulang', 20)->nullable(); // kembali_kelas|istirahat_asrama|dijemput_wali|dirujuk_rs
            $table->boolean('prioritas')->default(false);
            $table->string('rujukan_ke', 150)->nullable();
            $table->dateTime('waktu_selesai')->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'waktu_datang']);
            $table->index(['santri_id', 'waktu_datang']);
            $table->index(['prioritas', 'waktu_datang']);
        });

        Schema::create('uks_pemeriksaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal');
            $table->decimal('tinggi_cm', 5, 1)->nullable();
            $table->decimal('berat_kg', 5, 1)->nullable();
            $table->decimal('imt', 4, 1)->nullable();
            $table->string('kategori_imt', 15)->nullable();
            $table->string('gigi', 15)->nullable(); // baik|perlu_perawatan
            $table->string('mata', 15)->nullable(); // normal|perlu_rujukan
            $table->string('visus', 30)->nullable(); // mis. "6/6 – 6/9"
            $table->text('catatan')->nullable(); // encrypted
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'tanggal']);
        });

        Schema::create('imunisasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->string('jenis', 60);
            $table->unsignedTinyInteger('dosis')->default(1);
            $table->date('tanggal');
            $table->string('pelaksana', 150)->nullable();
            $table->string('catatan', 255)->nullable();
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'jenis']);
        });

        // 7 Kebiasaan Anak Indonesia Hebat: satu baris per santri per hari.
        Schema::create('kebiasaan_harian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal');
            $table->boolean('bangun_pagi')->default(false);
            $table->boolean('beribadah')->default(false);
            $table->boolean('berolahraga')->default(false);
            $table->boolean('makan_sehat')->default(false);
            $table->boolean('gemar_belajar')->default(false);
            $table->boolean('bermasyarakat')->default(false);
            $table->boolean('tidur_cepat')->default(false);
            $table->unsignedTinyInteger('skor'); // 0–7
            $table->string('sumber', 12); // santri|wali|musyrif|wali_kelas|staf
            $table->string('catatan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['santri_id', 'tanggal']);
            $table->index(['unit_id', 'tanggal']);
        });

        Schema::create('ekskul', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = lintas unit
            $table->string('nama', 100);
            $table->string('bidang', 15); // olahraga|seni|bahasa|keagamaan|sains|teknologi|kepemimpinan|lainnya
            $table->foreignId('pembina_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->string('jadwal', 150)->nullable();
            $table->string('tempat', 100)->nullable();
            $table->unsignedSmallInteger('kapasitas')->default(30);
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ekskul_anggota', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ekskul_id')->constrained('ekskul');
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->string('peran', 30)->default('anggota'); // anggota|ketua|wakil|sekretaris|bendahara
            $table->string('nilai_ganjil', 1)->nullable(); // A|B|C|D
            $table->string('nilai_genap', 1)->nullable();
            $table->string('deskripsi', 255)->nullable();
            $table->date('keluar_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ekskul_id', 'santri_id', 'tahun_ajaran_id']);
        });

        Schema::create('ekskul_presensi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ekskul_id')->constrained('ekskul');
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal');
            $table->string('status', 8); // hadir|izin|sakit|alpa
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ekskul_id', 'santri_id', 'tanggal']);
        });

        Schema::create('survei_aman', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('judul', 150);
            $table->string('kode', 8)->unique(); // kode masuk dibagikan di kelas/kamar
            $table->date('mulai');
            $table->date('selesai');
            $table->string('status', 8)->default('dibuka'); // dibuka|ditutup
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        // Jawaban anonim: TIDAK ada santri_id/IP; hanya kelas (opsional) dan jenis kelamin.
        Schema::create('survei_aman_jawaban', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survei_aman_id')->constrained('survei_aman');
            $table->foreignId('kelas_id')->nullable()->constrained('kelas')->nullOnDelete();
            $table->string('jk', 1)->nullable();
            $table->json('jawaban'); // butir => 1–4
            $table->unsignedTinyInteger('skor'); // 0–100 (makin tinggi makin aman)
            $table->boolean('merasa_tidak_aman')->default(false);
            $table->timestamp('created_at')->nullable();

            $table->index('survei_aman_id');
        });

        // Identitas pelapor (mode rahasia/biasa) dan isi laporan dienkripsi (SPEC §14).
        Schema::create('laporan_perundungan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('kode_lacak', 12)->unique();
            $table->string('mode', 8); // anonim|rahasia|biasa
            $table->text('pelapor_nama')->nullable(); // encrypted; selalu null untuk anonim
            $table->text('pelapor_kontak')->nullable(); // encrypted
            $table->string('jenis', 10); // fisik|verbal|sosial|siber|seksual|lainnya
            $table->string('lokasi', 150)->nullable();
            $table->date('tanggal_kejadian')->nullable();
            $table->text('korban'); // encrypted
            $table->text('terlapor')->nullable(); // encrypted
            $table->text('uraian'); // encrypted
            $table->string('status', 20)->default('baru'); // baru|ditelaah|ditindaklanjuti|selesai
            $table->text('tanggapan')->nullable(); // encrypted; dapat dibaca pelapor lewat kode lacak
            $table->foreignId('kasus_bk_id')->nullable()->constrained('kasus_bk')->nullOnDelete();
            $table->foreignId('ditangani_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['laporan_perundungan', 'survei_aman_jawaban', 'survei_aman', 'ekskul_presensi', 'ekskul_anggota', 'ekskul', 'kebiasaan_harian', 'imunisasi', 'uks_pemeriksaan', 'uks_kunjungan'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

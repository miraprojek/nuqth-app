<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 — Tahfidz, BTQ & Halaqah (SPEC §6.7, §7.4): referensi mushaf (114 surah, 6.236 ayat),
 * halaqah + anggota, target, setoran hafalan, capaian per santri (ringkasan 30 juz), ujian tasmi', level BTQ.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Referensi (diisi MushafSeeder dari database/data/quran_ayat.json; bukan data bisnis → tanpa soft delete).
        Schema::create('quran_surah', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary(); // nomor surah 1–114
            $table->string('nama_latin', 40);
            $table->string('nama_arab', 40);
            $table->string('arti', 60);
            $table->unsignedSmallInteger('jumlah_ayat');
            $table->string('tempat', 10); // makkiyah|madaniyah
            $table->unsignedSmallInteger('ayat_awal'); // indeks global ayat pertama (1–6236)
        });

        Schema::create('quran_ayat', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary(); // indeks global 1–6236
            $table->unsignedSmallInteger('surah_id');
            $table->unsignedSmallInteger('ayat');
            $table->unsignedTinyInteger('juz');

            $table->unique(['surah_id', 'ayat']);
            $table->index('juz');
        });

        Schema::create('halaqah', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->string('nama', 100);
            $table->string('jenis', 10)->default('tahfidz'); // tahfidz|btq
            $table->foreignId('pembimbing_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->string('jadwal', 150)->nullable();
            $table->string('tempat', 100)->nullable();
            $table->unsignedSmallInteger('kapasitas')->default(15);
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'jenis', 'is_aktif']);
        });

        // Riwayat keanggotaan; baris aktif = selesai null. santri.halaqah_id menunjuk halaqah tahfidz aktif.
        Schema::create('halaqah_anggota', function (Blueprint $table) {
            $table->id();
            $table->foreignId('halaqah_id')->constrained('halaqah');
            $table->foreignId('santri_id')->constrained('santri');
            $table->string('jenis', 10); // salinan jenis halaqah (satu halaqah aktif per jenis)
            $table->date('mulai');
            $table->date('selesai')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['halaqah_id', 'selesai']);
            $table->index(['santri_id', 'jenis', 'selesai']);
        });

        Schema::create('tahfidz_target', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->foreignId('kelas_id')->nullable()->constrained('kelas');
            $table->json('juz'); // daftar juz yang ditargetkan, mis. [30, 29]
            $table->date('mulai');
            $table->date('target_selesai');
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tahun_ajaran_id', 'santri_id']);
            $table->index(['tahun_ajaran_id', 'kelas_id']);
        });

        Schema::create('setoran_hafalan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('halaqah_id')->nullable()->constrained('halaqah')->nullOnDelete();
            $table->date('tanggal');
            $table->string('jenis', 10); // ziyadah|murajaah|tasmi
            $table->unsignedSmallInteger('surah_awal');
            $table->unsignedSmallInteger('ayat_awal');
            $table->unsignedSmallInteger('surah_akhir');
            $table->unsignedSmallInteger('ayat_akhir');
            $table->unsignedSmallInteger('indeks_awal'); // indeks global (1–6236) untuk hitung capaian
            $table->unsignedSmallInteger('indeks_akhir');
            $table->unsignedSmallInteger('jumlah_ayat');
            $table->unsignedTinyInteger('juz_awal');
            $table->unsignedTinyInteger('juz_akhir');
            $table->string('halaman', 15)->nullable(); // mis. "582" atau "582-583"
            $table->unsignedTinyInteger('nilai_kelancaran');
            $table->unsignedTinyInteger('nilai_tajwid');
            $table->string('predikat', 20);
            $table->boolean('lulus');
            $table->foreignId('penguji_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('catatan', 500)->nullable();
            $table->string('kanal', 10)->default('web');
            $table->string('alasan_batal', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'tanggal']);
            $table->index(['halaqah_id', 'tanggal']);
            $table->index(['unit_id', 'tanggal']);
        });

        // Ringkasan capaian (dihitung ulang dari setoran ziyadah yang lulus) agar daftar & progres 30 juz cepat.
        Schema::create('tahfidz_capaian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->unique()->constrained('santri');
            $table->unsignedSmallInteger('ayat_hafal')->default(0);
            $table->unsignedTinyInteger('juz_penuh')->default(0);
            $table->json('per_juz'); // 30 angka: ayat hafal per juz
            $table->date('setoran_terakhir')->nullable();
            $table->timestamps();
        });

        Schema::create('tasmi_ujian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->unsignedTinyInteger('juz');
            $table->date('tanggal');
            $table->foreignId('penguji_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('nilai_kelancaran');
            $table->unsignedTinyInteger('nilai_tajwid');
            $table->unsignedTinyInteger('nilai_fashahah');
            $table->decimal('nilai_akhir', 5, 2);
            $table->string('predikat', 20);
            $table->boolean('lulus');
            $table->string('catatan', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'juz']);
        });

        Schema::create('btq_level', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = berlaku semua unit
            $table->string('kode', 20);
            $table->string('nama', 60);
            $table->unsignedSmallInteger('urutan');
            $table->string('keterangan', 255)->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['unit_id', 'kode']);
        });

        // Riwayat level BTQ santri; baris aktif = selesai null.
        Schema::create('btq_santri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('btq_level_id')->constrained('btq_level');
            $table->date('mulai');
            $table->date('selesai')->nullable();
            $table->unsignedTinyInteger('nilai_kenaikan')->nullable(); // nilai ujian saat naik DARI level ini
            $table->foreignId('penguji_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('catatan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['santri_id', 'selesai']);
        });
    }

    public function down(): void
    {
        foreach (['btq_santri', 'btq_level', 'tasmi_ujian', 'tahfidz_capaian', 'setoran_hafalan', 'tahfidz_target', 'halaqah_anggota', 'halaqah', 'quran_ayat', 'quran_surah'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

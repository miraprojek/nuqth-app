<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12E-1 (D-188): mesin instrumen Analisis Potensi generik. Semuanya aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        };

        Schema::create('potensi_instrumen', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = instrumen global bawaan
            $table->string('kode', 30);
            $table->string('jenis_analisis', 12); // KM|VAK|EQ|SQ|IQ
            $table->string('nama', 200);
            $table->text('deskripsi')->nullable();
            $table->string('responden', 15); // SANTRI|WALI_SANTRI|GURU
            $table->foreignId('dimensi_ref_id')->nullable()->constrained('potensi_instrumen'); // versi ortu/guru memakai dimensi KM
            $table->string('skala', 20);
            $table->string('metode_skor', 20);
            $table->decimal('ambang_dominan', 5, 2)->nullable();
            $table->boolean('fallback_maks')->default(true);
            $table->boolean('acak_soal')->default(true);
            $table->unsignedSmallInteger('batas_waktu_menit')->nullable();
            $table->unsignedSmallInteger('min_detik_wajar')->nullable(); // per 80 butir, diskalakan menurut jumlah butir
            $table->text('petunjuk')->nullable();
            $table->text('disclaimer');
            $table->string('status_validasi', 10)->default('UJI_COBA'); // BAKU|UJI_COBA
            $table->unsignedSmallInteger('versi')->default(1);
            $table->boolean('aktif')->default(false);
            $table->unsignedSmallInteger('urut')->default(0);
            $pembuat($table);
            $table->unique(['unit_id', 'kode', 'versi']);
        });

        Schema::create('potensi_dimensi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('instrumen_id')->constrained('potensi_instrumen');
            $table->string('kode', 10);
            $table->unsignedSmallInteger('urut');
            $table->string('nama', 100);
            $table->string('nama_en', 100)->nullable();
            $table->string('warna', 7)->nullable();
            $table->string('ikon', 40)->nullable();
            $table->json('deskripsi');
            $table->boolean('aktif')->default(true);
            $pembuat($table);
            $table->unique(['instrumen_id', 'kode']);
        });

        Schema::create('potensi_butir', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('instrumen_id')->constrained('potensi_instrumen');
            $table->string('kode_butir', 20);
            $table->unsignedSmallInteger('no_urut');
            $table->text('teks');
            $table->string('kode_dimensi', 10); // RAHASIA: tidak pernah dikirim ke peserta
            $table->string('arah', 8)->default('POSITIF');
            $table->json('opsi')->nullable();
            $table->string('kunci', 10)->nullable(); // RAHASIA
            $table->string('media_url')->nullable();
            $table->boolean('aktif')->default(true);
            $pembuat($table);
            $table->unique(['instrumen_id', 'kode_butir']);
            $table->index(['instrumen_id', 'no_urut']);
        });

        Schema::create('potensi_kategori', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('instrumen_id')->constrained('potensi_instrumen');
            $table->string('dimensi_kode', 10)->nullable();
            $table->decimal('batas_atas', 6, 2);
            $table->string('label', 40);
            $table->string('warna', 7)->nullable();
            $pembuat($table);
        });

        Schema::create('potensi_teks', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = bawaan; baris unit menimpa kunci yang sama
            $table->string('jenis_analisis', 12)->default('KM');
            $table->string('kategori', 40);
            $table->string('kunci', 60);
            $table->unsignedSmallInteger('urut')->default(0);
            $table->string('judul', 200)->nullable();
            $table->text('isi');
            $table->json('data')->nullable(); // bidang terstruktur, mis. arketipe {bidang}
            $table->boolean('aktif')->default(true);
            $pembuat($table);
            $table->unique(['unit_id', 'jenis_analisis', 'kategori', 'kunci'], 'potensi_teks_kunci_unik');
        });

        Schema::create('potensi_sesi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->foreignId('instrumen_id')->constrained('potensi_instrumen');
            $table->string('nama', 150);
            $table->string('responden', 15);
            $table->json('kelas_ids');
            $table->dateTime('mulai')->nullable();
            $table->dateTime('selesai')->nullable();
            $table->boolean('acak_soal')->default(true);
            $table->boolean('tampil_hasil')->default(true);
            $table->string('status', 10)->default('DRAFT'); // DRAFT|AKTIF|DITUTUP
            $pembuat($table);
            $table->index(['unit_id', 'status']);
        });

        Schema::create('potensi_lembar', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('sesi_id')->constrained('potensi_sesi');
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('kelas_id')->nullable()->constrained('kelas'); // dibekukan saat mulai
            $table->string('responden', 15);
            $table->foreignId('penilai_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('slot', 80)->nullable()->unique(); // sesi-santri-responden-penilai; null setelah direset
            $table->json('jawaban');
            $table->json('urutan');
            $table->unsignedTinyInteger('progres')->default(0);
            $table->dateTime('mulai_at')->nullable();
            $table->dateTime('selesai_at')->nullable();
            $table->unsignedInteger('durasi_detik')->nullable();
            $table->string('status', 10)->default('PROSES'); // PROSES|SELESAI|DIRESET
            $table->string('sumber', 12)->default('DARING'); // DARING|KERTAS|IMPOR
            $table->string('device', 150)->nullable();
            $pembuat($table);
            $table->index(['sesi_id', 'status']);
        });

        Schema::create('potensi_hasil', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('lembar_id')->unique()->constrained('potensi_lembar');
            $table->foreignId('sesi_id')->constrained('potensi_sesi');
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('kelas_id')->nullable()->constrained('kelas');
            $table->foreignId('instrumen_id')->constrained('potensi_instrumen');
            $table->string('jenis_analisis', 12);
            $table->string('responden', 15);
            $table->json('skor');
            $table->json('maks');
            $table->json('persen');
            $table->json('kategori');
            $table->json('rerata')->nullable();
            $table->decimal('skor_total', 7, 2)->nullable();
            $table->decimal('persentil', 5, 2)->nullable();
            $table->json('dominan');
            $table->string('dasar_dominan', 10)->nullable();
            $table->json('urutan');
            $table->string('gaya_belajar', 60)->nullable();
            $table->json('flag_kualitas');
            $table->json('narasi');
            $table->string('label_profil', 80)->nullable();
            $table->foreignId('dokumen_verifikasi_id')->nullable()->constrained('dokumen_verifikasi');
            $table->unsignedSmallInteger('versi_mesin');
            $table->dateTime('dihitung_at');
            $pembuat($table);
            $table->index(['santri_id', 'jenis_analisis', 'dihitung_at']);
            $table->index(['sesi_id', 'kelas_id']);
        });

        Schema::create('potensi_grouping', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('sesi_id')->constrained('potensi_sesi');
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->string('jenis_analisis', 12)->default('KM');
            $table->string('nama', 150);
            $table->string('metode', 10); // HETEROGEN|HOMOGEN
            $table->unsignedSmallInteger('jml_kelompok');
            $table->json('parameter');
            $table->json('hasil');
            $pembuat($table);
            $table->index(['sesi_id', 'kelas_id']);
        });

        // Antrean cetak massal, pola `rapor_cetak`.
        Schema::create('potensi_cetak', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('sesi_id')->constrained('potensi_sesi');
            $table->foreignId('kelas_id')->constrained('kelas');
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
        });
    }

    public function down(): void
    {
        foreach (['cetak', 'grouping', 'hasil', 'lembar', 'sesi', 'teks', 'kategori', 'butir', 'dimensi', 'instrumen'] as $t) {
            Schema::dropIfExists("potensi_{$t}");
        }
    }
};

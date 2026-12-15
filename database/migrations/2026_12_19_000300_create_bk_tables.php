<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 — BK & Kedisiplinan (SPEC §6.7, §7.4): kategori poin (pelanggaran & prestasi), catatan pelanggaran,
 * prestasi santri (poin plus), ambang poin → tindakan otomatis, surat panggilan wali (PDF), kasus & rujukan,
 * konseling (catatan terenkripsi), tes minat RIASEC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pelanggaran_kategori', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = berlaku semua unit
            $table->string('kode', 20);
            $table->string('nama', 150);
            $table->string('jenis', 12); // pelanggaran|prestasi
            $table->string('tingkat', 6)->nullable(); // ringan|sedang|berat (pelanggaran)
            $table->unsignedSmallInteger('poin');
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['unit_id', 'kode']);
        });

        Schema::create('ambang_poin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->unsignedSmallInteger('poin_minimal');
            $table->string('tindakan', 20); // teguran_lisan|teguran_tertulis|surat_panggilan|skorsing
            $table->string('label', 100);
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'poin_minimal']);
        });

        Schema::create('pelanggaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('pelanggaran_kategori_id')->constrained('pelanggaran_kategori');
            $table->dateTime('waktu');
            $table->unsignedSmallInteger('poin'); // salinan poin kategori saat dicatat
            $table->string('uraian', 500)->nullable();
            $table->string('lokasi', 100)->nullable();
            $table->string('sumber', 20)->default('manual'); // manual|keamanan_kelas|asrama|agent
            $table->string('status', 10)->default('tercatat'); // tercatat|batal
            $table->string('alasan_batal', 255)->nullable();
            $table->foreignId('pelapor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'tahun_ajaran_id', 'status']);
            $table->index(['unit_id', 'waktu']);
        });

        Schema::create('prestasi_santri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('pelanggaran_kategori_id')->nullable()->constrained('pelanggaran_kategori')->nullOnDelete();
            $table->string('judul', 200);
            $table->string('bidang', 15); // akademik|tahfidz|bahasa|olahraga|seni|keagamaan|kepemimpinan|teknologi|lainnya
            $table->string('tingkat', 15); // pondok|kecamatan|kabupaten|provinsi|nasional|internasional
            $table->string('peringkat', 60)->nullable(); // mis. Juara 1, Harapan 2, Peserta terbaik
            $table->string('penyelenggara', 150)->nullable();
            $table->date('tanggal');
            $table->unsignedSmallInteger('poin')->default(0); // poin plus pengurang poin pelanggaran
            $table->string('status', 10)->default('tercatat'); // tercatat|batal
            $table->string('alasan_batal', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'tahun_ajaran_id', 'status']);
            $table->index(['unit_id', 'bidang', 'tingkat']);
        });

        Schema::create('surat_panggilan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->foreignId('santri_id')->constrained('santri');
            $table->string('nomor', 40)->nullable()->unique(); // diberikan saat terbit
            $table->string('perihal', 150);
            $table->text('alasan');
            $table->unsignedSmallInteger('poin')->nullable(); // poin bersih saat surat dibuat
            $table->dateTime('jadwal_panggil');
            $table->string('tempat', 150);
            $table->string('status', 12)->default('draf'); // draf|terbit|terkirim|selesai|batal
            $table->boolean('otomatis')->default(false); // diterbitkan pemicu ambang poin
            $table->string('pdf_path', 255)->nullable();
            $table->dateTime('diterbitkan_pada')->nullable();
            $table->foreignId('diterbitkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dikirim_pada')->nullable();
            $table->string('kehadiran_wali', 12)->nullable(); // hadir|tidak_hadir|diwakilkan
            $table->text('hasil_pertemuan')->nullable();
            $table->string('alasan_batal', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'status']);
            $table->index(['unit_id', 'status']);
        });

        // Tindakan yang dipicu ambang (sekali per ambang per tahun ajaran).
        Schema::create('tindakan_disiplin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('ambang_poin_id')->constrained('ambang_poin');
            $table->string('tindakan', 20);
            $table->unsignedSmallInteger('poin_saat_itu');
            $table->date('tanggal');
            $table->foreignId('surat_panggilan_id')->nullable()->constrained('surat_panggilan')->nullOnDelete();
            $table->string('status', 12)->default('perlu_tindak'); // perlu_tindak|selesai
            $table->string('catatan', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['santri_id', 'tahun_ajaran_id', 'ambang_poin_id'], 'tindakan_disiplin_unik');
            $table->index(['unit_id', 'status']);
        });

        Schema::create('kasus_bk', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->string('judul', 150);
            $table->string('kategori', 20); // disiplin|akademik|sosial|keluarga|perundungan|kesehatan_mental|lainnya
            $table->string('status', 12)->default('terbuka'); // terbuka|ditangani|dirujuk|selesai
            $table->date('tanggal_buka');
            $table->date('tanggal_tutup')->nullable();
            $table->string('ringkasan', 500)->nullable(); // ringkasan umum, BUKAN catatan konseling
            $table->string('rujukan_ke', 150)->nullable(); // psikolog, puskesmas, dll.
            $table->string('sumber', 20)->default('manual'); // manual|perundungan|kejadian_asrama|keamanan_kelas|disiplin
            $table->unsignedBigInteger('sumber_id')->nullable();
            $table->foreignId('penanggung_jawab_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'status']);
            $table->index(['santri_id', 'status']);
        });

        Schema::table('kejadian_asrama', function (Blueprint $table) {
            $table->foreign('kasus_bk_id')->references('id')->on('kasus_bk')->nullOnDelete();
        });

        // Catatan & tindak lanjut terenkripsi (SPEC §14); hanya konselor & mudir yang dapat membuka (D-068).
        Schema::create('konseling', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->string('jenis', 10); // individu|kelompok
            $table->foreignId('kasus_bk_id')->nullable()->constrained('kasus_bk')->nullOnDelete();
            $table->dateTime('waktu');
            $table->string('topik', 150); // judul umum, tidak memuat isi sesi
            $table->text('catatan'); // encrypted
            $table->text('tindak_lanjut')->nullable(); // encrypted
            $table->foreignId('konselor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'waktu']);
        });

        Schema::create('konseling_peserta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('konseling_id')->constrained('konseling')->cascadeOnDelete();
            $table->foreignId('santri_id')->constrained('santri');

            $table->unique(['konseling_id', 'santri_id']);
        });

        Schema::create('tes_riasec', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal');
            $table->json('jawaban'); // nomor butir => 0|1
            $table->json('skor'); // R I A S E C => 0–100
            $table->string('kode', 3); // tiga tipe teratas, mis. "SAE"
            $table->json('rekomendasi'); // bahan diskusi, bukan keputusan
            $table->string('catatan_konselor', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'tanggal']);
        });
    }

    public function down(): void
    {
        Schema::table('kejadian_asrama', fn (Blueprint $table) => $table->dropForeign(['kasus_bk_id']));

        foreach (['tes_riasec', 'konseling_peserta', 'konseling', 'kasus_bk', 'tindakan_disiplin', 'surat_panggilan', 'prestasi_santri', 'pelanggaran', 'ambang_poin', 'pelanggaran_kategori'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

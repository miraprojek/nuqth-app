<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tahap 12C-1 — CBT mesin baru (D-146): bank soal, sesi bergiliran, pengawas, arsip sesi.
     * Hanya menambah kolom/tabel; ujian dan soal lama tetap utuh (`bank_soal_id` kosong = mesin lama).
     */
    public function up(): void
    {
        Schema::create('bank_soal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('mapel_id')->constrained('mapel');
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete(); // pemilik
            $table->string('nama', 150);
            $table->unsignedTinyInteger('tingkat')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->dateTime('dikunci_pada', 6)->nullable(); // terisi saat peserta pertama mulai mengerjakan
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps(6); // updated_at = versi cache paket soal
            $table->softDeletes('deleted_at', 6);

            $table->index(['unit_id', 'mapel_id']);
        });

        Schema::create('soal_gambar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_soal_id')->constrained('bank_soal');
            $table->string('path');
            $table->string('mime', 30);
            $table->unsignedInteger('ukuran');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('soal', function (Blueprint $table) {
            $table->foreignId('bank_soal_id')->nullable()->after('mapel_id')->constrained('bank_soal');
            $table->unsignedSmallInteger('nomor')->nullable()->after('bank_soal_id');
            $table->json('opsi_json')->nullable()->after('kunci');
            $table->json('kunci_json')->nullable()->after('opsi_json');
            $table->decimal('bobot', 6, 2)->default(1)->after('kunci_json');
            $table->string('mode_skor', 8)->default('parsial')->after('bobot'); // parsial|mutlak
            $table->char('level_kognitif', 2)->nullable()->after('mode_skor'); // C1–C6
            $table->string('arah_teks', 5)->default('auto')->after('level_kognitif'); // auto|rtl|ltr

            $table->index(['bank_soal_id', 'nomor']);
        });

        Schema::table('ujian', function (Blueprint $table) {
            $table->foreignId('ujian_event_id')->nullable()->after('unit_id')->constrained('ujian_event');
            $table->foreignId('bank_soal_id')->nullable()->after('mapel_id')->constrained('bank_soal');
            $table->unsignedSmallInteger('batas_telat_menit')->default(15)->after('durasi_menit');
            $table->unsignedSmallInteger('jumlah_soal_tampil')->default(0)->after('batas_telat_menit'); // 0 = semua
            $table->boolean('pakai_token')->default(true)->after('acak_opsi');
            $table->unsignedSmallInteger('token_interval_menit')->default(15)->after('pakai_token');
            $table->boolean('izinkan_cetak')->default(false)->after('tampilkan_nilai');
            $table->unsignedTinyInteger('max_pelanggaran')->default(3)->after('izinkan_cetak');
            $table->json('sesi_json')->nullable()->after('selesai'); // ["2026-12-15 08:00:00", …] maks. 6
        });

        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->foreignId('ujian_event_peserta_id')->nullable()->after('kelas_id')->constrained('ujian_event_peserta');
            $table->unsignedTinyInteger('sesi_ke')->default(1)->after('ujian_event_peserta_id');
            $table->foreignId('ruang_id')->nullable()->after('sesi_ke')->constrained('ruang')->nullOnDelete();
            $table->char('resume_hash', 64)->nullable()->after('sesi_id');
            $table->unsignedSmallInteger('pelanggaran')->default(0)->after('pindah_tab');
            $table->unsignedSmallInteger('pel_reset')->default(0)->after('pelanggaran'); // generasi hitungan peringatan
            $table->json('urutan_soal_json')->nullable()->after('urutan_opsi');
            $table->unsignedSmallInteger('jumlah_terjawab')->default(0)->after('urutan_soal_json');
            $table->dateTime('sinkron_pada')->nullable()->after('jumlah_terjawab');
            $table->decimal('nilai_objektif', 7, 2)->nullable()->after('skor_maks'); // jumlah skor butir objektif
            $table->decimal('nilai_esai', 7, 2)->nullable()->after('nilai_objektif');
            $table->string('hadir_status', 10)->nullable()->after('perlu_koreksi'); // hadir|izin|sakit|alfa
            $table->string('hadir_metode', 6)->nullable()->after('hadir_status'); // ujian|qr|manual
            $table->dateTime('hadir_pada')->nullable()->after('hadir_metode');
            $table->foreignId('hadir_oleh')->nullable()->after('hadir_pada')->constrained('users')->nullOnDelete();

            $table->index(['status', 'batas_pada']);
        });

        Schema::table('jawaban', function (Blueprint $table) {
            $table->decimal('skor_maks', 6, 2)->nullable()->after('skor');
            $table->decimal('skor_saran', 6, 2)->nullable()->after('skor_maks');
            $table->string('sumber_saran', 10)->nullable()->after('skor_saran'); // kata_kunci|ai
            $table->string('alasan_saran', 500)->nullable()->after('sumber_saran');
        });

        Schema::create('ujian_pengawas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_id')->constrained('ujian')->cascadeOnDelete();
            $table->foreignId('ruang_id')->nullable()->constrained('ruang')->nullOnDelete(); // kosong = semua ruang
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['pegawai_id', 'ujian_id']);
        });

        Schema::create('ujian_sesi_arsip', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_id')->constrained('ujian');
            $table->foreignId('santri_id')->constrained('santri');
            $table->json('data'); // salinan peserta + jawaban + kejadian sebelum dihapus
            $table->string('alasan', 300);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ujian_id', 'santri_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ujian_sesi_arsip');
        Schema::dropIfExists('ujian_pengawas');

        Schema::table('jawaban', fn (Blueprint $table) => $table->dropColumn(['skor_maks', 'skor_saran', 'sumber_saran', 'alasan_saran']));

        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->dropIndex(['status', 'batas_pada']);
            foreach (['ujian_event_peserta_id', 'ruang_id', 'hadir_oleh'] as $kolom) {
                $table->dropConstrainedForeignId($kolom);
            }
            $table->dropColumn(['sesi_ke', 'resume_hash', 'pelanggaran', 'pel_reset', 'urutan_soal_json', 'jumlah_terjawab', 'sinkron_pada', 'nilai_objektif', 'nilai_esai', 'hadir_status', 'hadir_metode', 'hadir_pada']);
        });

        Schema::table('ujian', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ujian_event_id');
            $table->dropConstrainedForeignId('bank_soal_id');
            $table->dropColumn(['batas_telat_menit', 'jumlah_soal_tampil', 'pakai_token', 'token_interval_menit', 'izinkan_cetak', 'max_pelanggaran', 'sesi_json']);
        });

        Schema::table('soal', function (Blueprint $table) {
            $table->dropForeign(['bank_soal_id']);
            $table->dropIndex(['bank_soal_id', 'nomor']);
            $table->dropColumn(['bank_soal_id', 'nomor', 'opsi_json', 'kunci_json', 'bobot', 'mode_skor', 'level_kognitif', 'arah_teks']);
        });

        Schema::dropIfExists('soal_gambar');
        Schema::dropIfExists('bank_soal');
    }
};

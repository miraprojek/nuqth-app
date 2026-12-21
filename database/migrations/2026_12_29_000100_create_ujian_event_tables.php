<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12C-1 (D-144): induk event ujian + satu identitas peserta ber-QR untuk CBT, Tulis, dan Lisan. */
    public function up(): void
    {
        Schema::create('ujian_jenis', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 100);
            $table->string('moda', 10); // tulis|lisan|cbt|campuran (bawaan saat membuat event)
            $table->string('setara', 10)->default('pas'); // App\Enums\JenisUjian, untuk komponen nilai
            $table->boolean('perlu_kartu')->default(true);
            $table->boolean('perlu_ruang')->default(true);
            $table->boolean('perlu_naskah')->default(false);
            $table->boolean('perlu_berita_acara')->default(false);
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Data acuan (bukan data demo): diisi di migrasi agar pemasangan lama langsung bisa membuat event.
        $jenis = [
            ['PTS', 'Penilaian Tengah Semester', 'campuran', 'pts', 1, 0], ['PAS', 'Penilaian Akhir Semester', 'campuran', 'pas', 1, 1],
            ['PAT', 'Penilaian Akhir Tahun', 'campuran', 'pas', 1, 1], ['SAS', 'Sumatif Akhir Semester', 'campuran', 'pas', 1, 1],
            ['SAT', 'Sumatif Akhir Tahun', 'campuran', 'pas', 1, 1], ['STS', 'Sumatif Tengah Semester', 'campuran', 'pts', 1, 0],
            ['US', 'Ujian Sekolah', 'tulis', 'pas', 1, 1], ['UKK', 'Uji Kompetensi Keahlian', 'campuran', 'pas', 0, 1],
            ['TKA', 'Tes Kemampuan Akademik', 'cbt', 'pas', 0, 1], ['Syafahi', 'Ujian Lisan (Syafahi)', 'lisan', 'lisan', 0, 1],
            ['Tahriri', 'Ujian Tulis (Tahriri)', 'tulis', 'pas', 1, 1],
        ];
        DB::table('ujian_jenis')->insert(array_map(fn (array $j, int $i): array => [
            'kode' => $j[0], 'nama' => $j[1], 'moda' => $j[2], 'setara' => $j[3], 'perlu_naskah' => $j[4], 'perlu_berita_acara' => $j[5],
            'urutan' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
        ], $jenis, array_keys($jenis)));

        Schema::create('ujian_event', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained(); // unit penyelenggara
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->string('jenis_ujian', 20); // ujian_jenis.kode
            $table->foreign('jenis_ujian')->references('kode')->on('ujian_jenis')->cascadeOnUpdate();
            $table->string('nama', 150);
            $table->string('moda_utama', 10); // tulis|lisan|cbt|campuran
            $table->string('jalur', 12); // pondok_tmi|formal|keduanya
            $table->string('pola_no_peserta', 60);
            $table->boolean('pisah_jk')->default(false);
            $table->boolean('termasuk_minggu')->default(false);
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('status', 12)->default('draft'); // draft|persiapan|berlangsung|koreksi|selesai|arsip
            $table->json('pengaturan')->nullable(); // ekstensi 12C-2 (tulis & lisan)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['unit_id', 'status']);
        });

        Schema::create('ujian_event_kelas', function (Blueprint $table) {
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->primary(['ujian_event_id', 'kelas_id']);
        });

        Schema::create('ujian_ruang_event', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->foreignId('ruang_id')->constrained('ruang');
            $table->unsignedTinyInteger('baris');
            $table->unsignedTinyInteger('kolom');
            $table->char('jk_khusus', 1)->nullable(); // L|P
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();
            $table->unique(['ujian_event_id', 'ruang_id']);
        });

        // `ujian_peserta` sudah dipakai Fase 4 untuk sesi pengerjaan CBT, jadi identitas peserta event memakai nama ini.
        Schema::create('ujian_event_peserta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->string('no_peserta', 40);
            $table->char('qr_acak', 24)->unique(); // token QR = acak + HMAC; acak diganti saat QR diperbarui
            $table->text('kode_akses'); // terenkripsi; dicetak di kartu
            $table->foreignId('ruang_id')->nullable()->constrained('ruang')->nullOnDelete();
            $table->unsignedSmallInteger('kursi')->nullable();
            $table->string('status_kelayakan', 12)->default('layak'); // layak|ditangguhkan|dispensasi
            $table->string('alasan_kelayakan', 300)->nullable();
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diputuskan_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['ujian_event_id', 'santri_id']);
            $table->unique(['ujian_event_id', 'no_peserta']);
            $table->unique(['ujian_event_id', 'ruang_id', 'kursi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ujian_event_peserta');
        Schema::dropIfExists('ujian_ruang_event');
        Schema::dropIfExists('ujian_event_kelas');
        Schema::dropIfExists('ujian_event');
        Schema::dropIfExists('ujian_jenis');
    }
};

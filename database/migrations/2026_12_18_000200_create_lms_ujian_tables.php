<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fase 4 — Bank soal, ujian/kuis & CBT, tugas (SPEC §6.3, §6.5, §7.3).
     */
    public function up(): void
    {
        Schema::create('soal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('mapel_id')->constrained('mapel');
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete(); // pembuat
            $table->string('jenis', 15); // pg|pg_kompleks|isian|esai|menjodohkan
            $table->text('pertanyaan');
            $table->string('bahasa', 10)->default('indonesia'); // indonesia|arab|inggris
            $table->string('bab', 100)->nullable();
            $table->string('kesulitan', 10)->default('sedang'); // mudah|sedang|sulit (rencana pembuat)
            $table->json('kunci')->nullable(); // isian: daftar jawaban yang diterima
            $table->text('pembahasan')->nullable();
            $table->decimal('indeks_kesukaran', 4, 3)->nullable(); // hasil analisis butir terakhir
            $table->decimal('daya_beda', 4, 3)->nullable();
            $table->unsignedSmallInteger('jumlah_dipakai')->default(0);
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['mapel_id', 'jenis']);
            $table->index(['unit_id', 'is_aktif']);
        });

        Schema::create('soal_opsi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('soal_id')->constrained('soal')->cascadeOnDelete();
            $table->unsignedTinyInteger('urutan');
            $table->text('teks');
            $table->text('pasangan')->nullable(); // menjodohkan: sisi kanan
            $table->boolean('is_benar')->default(false);
            $table->timestamps();

            $table->unique(['soal_id', 'urutan']);
        });

        Schema::create('ujian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('mapel_id')->constrained('mapel');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete(); // pembuat
            $table->string('judul', 150);
            $table->string('jenis', 10); // uh|pts|pas|kuis|lisan
            $table->string('mode', 10)->default('cbt'); // cbt|kertas|lisan
            $table->unsignedSmallInteger('durasi_menit')->default(60);
            $table->dateTime('mulai')->nullable();
            $table->dateTime('selesai')->nullable();
            $table->string('token', 8)->nullable();
            $table->boolean('acak_soal')->default(true);
            $table->boolean('acak_opsi')->default(true);
            $table->boolean('tampilkan_nilai')->default(false);
            $table->foreignId('komponen_nilai_id')->nullable()->constrained('komponen_nilai')->nullOnDelete();
            $table->string('status', 10)->default('draft'); // draft|terbit|selesai
            $table->json('analisis')->nullable();
            $table->dateTime('analisis_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'status']);
        });

        Schema::create('ujian_kelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_id')->constrained('ujian')->cascadeOnDelete();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('mapel_kelas_id')->nullable()->constrained('mapel_kelas')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ujian_id', 'kelas_id']);
        });

        Schema::create('ujian_soal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_id')->constrained('ujian')->cascadeOnDelete();
            $table->foreignId('soal_id')->constrained('soal');
            $table->unsignedSmallInteger('urutan');
            $table->unsignedTinyInteger('bobot')->default(1);
            $table->timestamps();

            $table->unique(['ujian_id', 'soal_id']);
        });

        Schema::create('ujian_peserta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_id')->constrained('ujian')->cascadeOnDelete();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->text('kode_akses'); // terenkripsi; dicetak di kartu peserta
            $table->string('status', 12)->default('belum'); // belum|mengerjakan|dijeda|selesai
            $table->dateTime('mulai_pada')->nullable();
            $table->dateTime('batas_pada')->nullable();
            $table->dateTime('dijeda_pada')->nullable();
            $table->dateTime('selesai_pada')->nullable();
            $table->string('sesi_id', 100)->nullable(); // kunci satu perangkat
            $table->string('ip', 45)->nullable();
            $table->unsignedSmallInteger('pindah_tab')->default(0);
            $table->json('urutan_soal')->nullable();
            $table->json('urutan_opsi')->nullable();
            $table->decimal('skor', 7, 2)->nullable();
            $table->decimal('skor_maks', 7, 2)->nullable();
            $table->decimal('nilai', 5, 2)->nullable();
            $table->boolean('perlu_koreksi')->default(false);
            $table->dateTime('dikirim_ke_nilai_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ujian_id', 'santri_id']);
            $table->index(['ujian_id', 'status']);
        });

        Schema::create('jawaban', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_peserta_id')->constrained('ujian_peserta')->cascadeOnDelete();
            $table->foreignId('soal_id')->constrained('soal');
            $table->json('jawaban')->nullable();
            $table->boolean('ragu')->default(false);
            $table->boolean('is_benar')->nullable();
            $table->decimal('skor', 6, 2)->nullable();
            $table->string('umpan_balik', 500)->nullable();
            $table->foreignId('dikoreksi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dikoreksi_pada')->nullable();
            $table->timestamps();

            $table->unique(['ujian_peserta_id', 'soal_id']);
        });

        Schema::create('ujian_kejadian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_peserta_id')->constrained('ujian_peserta')->cascadeOnDelete();
            $table->string('jenis', 20); // masuk|pindah_tab|jeda|lanjut|reset|selesai|waktu_habis|tambah_waktu
            $table->string('keterangan', 255)->nullable();
            $table->dateTime('pada');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ujian_peserta_id', 'jenis']);
        });

        Schema::create('tugas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('mapel_kelas_id')->constrained('mapel_kelas');
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->string('judul', 150);
            $table->text('instruksi');
            $table->dateTime('tenggat');
            $table->foreignId('komponen_nilai_id')->nullable()->constrained('komponen_nilai')->nullOnDelete();
            $table->string('lampiran')->nullable();
            $table->string('status', 10)->default('terbit'); // terbit|ditutup
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['mapel_kelas_id', 'status']);
        });

        Schema::create('tugas_kumpul', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tugas_id')->constrained('tugas');
            $table->foreignId('santri_id')->constrained('santri');
            $table->text('teks')->nullable();
            $table->string('berkas')->nullable();
            $table->dateTime('dikumpulkan_pada');
            $table->boolean('terlambat')->default(false);
            $table->decimal('nilai', 5, 2)->nullable();
            $table->string('umpan_balik', 1000)->nullable();
            $table->foreignId('dinilai_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dinilai_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tugas_id', 'santri_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tugas_kumpul');
        Schema::dropIfExists('tugas');
        Schema::dropIfExists('ujian_kejadian');
        Schema::dropIfExists('jawaban');
        Schema::dropIfExists('ujian_peserta');
        Schema::dropIfExists('ujian_soal');
        Schema::dropIfExists('ujian_kelas');
        Schema::dropIfExists('ujian');
        Schema::dropIfExists('soal_opsi');
        Schema::dropIfExists('soal');
    }
};

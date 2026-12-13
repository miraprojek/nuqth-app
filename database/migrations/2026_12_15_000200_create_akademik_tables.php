<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §7.3: kelas, kelas_santri (riwayat), mapel, mapel_kelas, jam_pelajaran, jadwal,
     * plus mutasi_santri (§6.1) dan impor_batch (Pusat Impor).
     */
    public function up(): void
    {
        Schema::create('kelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('tingkat');
            $table->string('nama', 50);
            $table->foreignId('wali_kelas_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->foreignId('ruang_id')->nullable()->constrained('ruang')->nullOnDelete();
            $table->string('profil_jam', 10)->default('pagi'); // profil jam pelajaran yang dipakai kelas
            $table->unsignedSmallInteger('kapasitas')->default(32);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tahun_ajaran_id', 'nama']);
            $table->index(['unit_id', 'tingkat']);
        });

        Schema::table('santri', function (Blueprint $table) {
            $table->foreign('kelas_id')->references('id')->on('kelas')->nullOnDelete();
        });

        Schema::create('kelas_santri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->string('status', 10)->default('aktif'); // aktif|naik|tinggal|lulus|pindah
            $table->date('mulai');
            $table->date('selesai')->nullable();
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Satu kelas aktif per santri, dijamin DB (pola D-018).
            $table->unsignedBigInteger('aktif_santri_id')
                ->nullable()
                ->storedAs("CASE WHEN status = 'aktif' THEN santri_id ELSE NULL END");
            $table->unique('aktif_santri_id');
            $table->index(['kelas_id', 'status']);
        });

        Schema::create('mapel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->string('kode', 20);
            $table->string('nama', 100);
            $table->string('nama_arab', 100)->nullable();
            $table->string('kelompok', 20); // diniyah|umum|muatan_lokal|kejuruan
            $table->unsignedTinyInteger('kkm')->default(70);
            $table->string('bahasa_pengantar', 10)->default('indonesia'); // arab|inggris|indonesia
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['unit_id', 'kode']);
        });

        Schema::create('mapel_kelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('mapel_id')->constrained('mapel');
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->unsignedTinyInteger('jam_per_minggu')->default(2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['kelas_id', 'mapel_id']);
            $table->index('pegawai_id');
        });

        Schema::create('jam_pelajaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->string('profil', 10); // pagi|sore|malam
            $table->unsignedTinyInteger('urutan');
            $table->time('mulai');
            $table->time('selesai');
            $table->boolean('is_istirahat')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['unit_id', 'profil', 'urutan']);
        });

        Schema::create('jadwal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('mapel_kelas_id')->constrained('mapel_kelas');
            $table->unsignedTinyInteger('hari'); // 1 = Senin … 7 = Ahad (ISO-8601)
            $table->foreignId('jam_pelajaran_id')->constrained('jam_pelajaran');
            $table->foreignId('ruang_id')->nullable()->constrained('ruang')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['kelas_id', 'hari', 'jam_pelajaran_id']);
            $table->index(['hari', 'ruang_id']);
        });

        Schema::create('mutasi_santri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->string('jenis', 15); // masuk|keluar|pindah_unit
            $table->date('tanggal');
            $table->foreignId('unit_asal_id')->nullable()->constrained('units');
            $table->foreignId('unit_tujuan_id')->nullable()->constrained('units');
            $table->string('sekolah_asal', 150)->nullable();
            $table->string('sekolah_tujuan', 150)->nullable();
            $table->string('alasan', 500);
            $table->string('nomor_surat', 60)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['jenis', 'tanggal']);
        });

        Schema::create('impor_batch', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 10); // santri|wali|pegawai
            $table->string('nama_berkas', 255);
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->unsignedSmallInteger('jumlah_baris');
            $table->unsignedSmallInteger('jumlah_berhasil');
            $table->unsignedSmallInteger('jumlah_dilewati');
            $table->unsignedSmallInteger('jumlah_galat');
            $table->json('ringkasan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impor_batch');
        Schema::dropIfExists('mutasi_santri');
        Schema::dropIfExists('jadwal');
        Schema::dropIfExists('jam_pelajaran');
        Schema::dropIfExists('mapel_kelas');
        Schema::dropIfExists('mapel');
        Schema::dropIfExists('kelas_santri');
        Schema::table('santri', function (Blueprint $table) {
            $table->dropForeign(['kelas_id']);
        });
        Schema::dropIfExists('kelas');
    }
};

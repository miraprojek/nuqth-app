<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3A — Kehadiran (SPEC §6.4, §7.3, §7.5): absensi harian & per sesi, jurnal mengajar,
 * ustadz pengganti, jadwal piket, laporan keamanan kelas, izin keluar/masuk santri, absensi pegawai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('izin_santri', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 40)->nullable()->unique(); // diberikan saat disetujui
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->string('jenis', 10); // keluar|pulang|sakit
            $table->string('keperluan', 255);
            $table->string('tujuan', 255)->nullable();
            $table->string('penjemput', 150)->nullable();
            $table->dateTime('mulai');
            $table->dateTime('rencana_kembali');
            $table->dateTime('aktual_keluar')->nullable();
            $table->dateTime('aktual_kembali')->nullable();
            $table->string('status', 12)->default('diajukan'); // diajukan|disetujui|ditolak|keluar|kembali|batal
            $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diputuskan_pada')->nullable();
            $table->string('alasan_tolak', 255)->nullable();
            $table->foreignId('petugas_keluar_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('petugas_kembali_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('lat_keluar', 10, 7)->nullable();
            $table->decimal('lng_keluar', 10, 7)->nullable();
            $table->decimal('lat_kembali', 10, 7)->nullable();
            $table->decimal('lng_kembali', 10, 7)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'status']);
            $table->index(['unit_id', 'status']);
        });

        Schema::create('absensi_harian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal');
            $table->string('status', 12); // hadir|sakit|izin|alpa|dispensasi
            $table->string('keterangan', 255)->nullable();
            $table->string('bukti', 255)->nullable(); // path di disk privat
            $table->string('metode', 10)->default('manual'); // manual|qr|rfid|wajah
            $table->string('kanal', 10)->default('web');
            $table->foreignId('izin_santri_id')->nullable()->constrained('izin_santri')->nullOnDelete();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['santri_id', 'tanggal']);
            $table->index(['kelas_id', 'tanggal']);
            $table->index(['unit_id', 'tanggal', 'status']);
        });

        Schema::create('absensi_sesi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jadwal_id')->constrained('jadwal');
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal');
            $table->string('status', 12);
            $table->string('metode', 10)->default('manual');
            $table->dateTime('waktu_scan')->nullable();
            $table->string('keterangan', 255)->nullable();
            $table->string('bukti', 255)->nullable();
            $table->string('kanal', 10)->default('web');
            $table->foreignId('izin_santri_id')->nullable()->constrained('izin_santri')->nullOnDelete();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['jadwal_id', 'tanggal', 'santri_id']);
            $table->index(['santri_id', 'tanggal']);
            $table->index(['kelas_id', 'tanggal']);
        });

        Schema::create('penugasan_pengganti', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jadwal_id')->constrained('jadwal');
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->date('tanggal');
            $table->foreignId('pegawai_asal_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->foreignId('pegawai_pengganti_id')->constrained('pegawai');
            $table->string('alasan', 255);
            $table->foreignId('ditugaskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['jadwal_id', 'tanggal']);
            $table->index(['pegawai_pengganti_id', 'tanggal']);
        });

        Schema::create('jurnal_mengajar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jadwal_id')->constrained('jadwal');
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->date('tanggal');
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete(); // yang benar-benar mengajar
            $table->foreignId('penugasan_pengganti_id')->nullable()->constrained('penugasan_pengganti')->nullOnDelete();
            $table->string('materi', 500);
            $table->text('catatan')->nullable();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diverifikasi_pada')->nullable();
            $table->string('catatan_verifikasi', 255)->nullable();
            $table->string('kanal', 10)->default('web');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['jadwal_id', 'tanggal']);
            $table->index(['pegawai_id', 'tanggal']);
            $table->index(['kelas_id', 'tanggal']);
            $table->index('diverifikasi_pada');
        });

        Schema::create('jadwal_piket', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->unsignedTinyInteger('hari'); // 1 = Senin … 7 = Ahad
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->string('tugas', 100)->default('Piket harian');
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['unit_id', 'hari', 'pegawai_id']);
        });

        Schema::create('laporan_keamanan_kelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('jadwal_id')->nullable()->constrained('jadwal')->nullOnDelete();
            $table->date('tanggal');
            $table->time('jam');
            $table->foreignId('pelapor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('catatan', 500)->nullable();
            $table->string('status', 15)->default('menunggu'); // menunggu|diteruskan_bk|selesai
            $table->foreignId('ditangani_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('ditangani_pada')->nullable();
            $table->text('tindak_lanjut')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'status']);
            $table->index(['kelas_id', 'tanggal']);
        });

        Schema::create('laporan_keamanan_santri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laporan_id')->constrained('laporan_keamanan_kelas')->cascadeOnDelete();
            $table->foreignId('santri_id')->constrained('santri');
            $table->string('keterangan', 255)->nullable();
            $table->timestamps();

            $table->unique(['laporan_id', 'santri_id']);
        });

        Schema::create('absensi_pegawai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->date('tanggal');
            $table->string('status', 12); // hadir|sakit|izin|cuti|dinas_luar|alpa
            $table->time('jam_masuk')->nullable();
            $table->time('jam_pulang')->nullable();
            $table->string('metode', 10)->default('manual');
            $table->string('keterangan', 255)->nullable();
            $table->string('kanal', 10)->default('web');
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['pegawai_id', 'tanggal']);
            $table->index(['tanggal', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absensi_pegawai');
        Schema::dropIfExists('laporan_keamanan_santri');
        Schema::dropIfExists('laporan_keamanan_kelas');
        Schema::dropIfExists('jadwal_piket');
        Schema::dropIfExists('jurnal_mengajar');
        Schema::dropIfExists('penugasan_pengganti');
        Schema::dropIfExists('absensi_sesi');
        Schema::dropIfExists('absensi_harian');
        Schema::dropIfExists('izin_santri');
    }
};

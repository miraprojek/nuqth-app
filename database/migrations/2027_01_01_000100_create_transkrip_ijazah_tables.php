<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12D-2 (D-180…D-184): transkrip, nilai ujian sekolah, ijazah + clearance, dan berkas alumni. Semuanya aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        };

        // Satu transkrip per santri × unit × jalur; terbit ulang memakai nomor yang sama.
        Schema::create('transkrip', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->string('jalur', 20); // pondok_tmi|formal
            $table->string('program', 20)->nullable();
            $table->unsignedSmallInteger('tahun');
            $table->unsignedInteger('urut');
            $table->string('nomor', 80)->unique();
            $table->date('tanggal_lulus')->nullable();
            $table->json('data'); // isi cetak yang dibekukan
            $table->foreignId('dokumen_verifikasi_id')->nullable()->constrained('dokumen_verifikasi');
            $table->timestamp('diterbitkan_pada')->nullable();
            $pembuat($table);
            $table->unique(['unit_id', 'tahun', 'urut']);
            $table->unique(['santri_id', 'unit_id', 'jalur']);
        });

        Schema::create('nilai_ujian_sekolah', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('mapel_id')->constrained('mapel');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->decimal('nilai', 5, 2)->nullable(); // null = tidak diujikan
            $table->string('sumber', 10)->default('manual'); // manual|event
            $table->foreignId('ujian_event_id')->nullable()->constrained('ujian_event');
            $pembuat($table);
            $table->unique(['santri_id', 'mapel_id', 'tahun_ajaran_id'], 'nus_santri_mapel_ta');
        });

        Schema::create('pengaturan_ijazah', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->unique()->constrained();
            $table->string('ornamen_path')->nullable(); // disk privat; kosong = ornamen contoh, belum boleh terbit
            $table->string('nomor_sk', 150)->nullable();
            $table->string('nspp', 30)->nullable();
            $table->string('nama_arab', 150)->nullable();
            $table->string('nama_latin', 150)->nullable();
            $table->string('lokasi_arab', 150)->nullable();
            $table->string('kota_arab', 80)->nullable();
            $table->string('redaksi_mengajar', 255)->nullable();
            $table->string('kode_serial', 40)->nullable(); // mis. PPTDA/04/RG
            $table->unsignedTinyInteger('bobot_rapor')->default(60);
            $table->unsignedTinyInteger('skala_hasil')->default(10); // مجموعة النتائج: 10 atau 100
            $table->json('syarat')->nullable(); // kode syarat clearance yang aktif
            $table->string('direktur_nama', 150)->nullable();
            $table->string('kepala_nama', 150)->nullable();
            $pembuat($table);
        });

        Schema::create('alumni_berkas', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->foreignId('alumni_id')->nullable()->constrained('alumni');
            $table->string('jenis', 20); // ijazah|transkrip|skl|lainnya
            $table->string('judul', 150);
            $table->string('path');
            $table->string('nama_asli', 191);
            $table->string('mime', 60);
            $table->unsignedInteger('ukuran');
            $table->char('sha256', 64);
            $pembuat($table);
        });

        // Minimal salah satu dari santri_id/alumni_id terisi (dijaga model).
        Schema::create('ijazah', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->foreignId('alumni_id')->nullable()->constrained('alumni');
            $table->foreignId('unit_id')->constrained();
            $table->string('jenis', 10); // pondok|umum
            $table->string('serial_no', 80)->unique();
            $table->string('nomor_skl', 80)->nullable();
            $table->string('daftar_qaid', 40)->nullable();
            $table->date('tanggal_lulus');
            $table->date('tanggal_terbit')->nullable();
            $table->json('data')->nullable(); // isi cetak ijazah pondok yang dibekukan
            $table->foreignId('alumni_berkas_id')->nullable()->constrained('alumni_berkas'); // scan ijazah umum
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diverifikasi_pada')->nullable();
            $table->foreignId('dokumen_verifikasi_id')->nullable()->constrained('dokumen_verifikasi');
            $pembuat($table);
            $table->unique(['santri_id', 'unit_id', 'jenis']);
        });

        Schema::create('ijazah_pengajuan', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->string('asal', 10); // portal|admin
            $table->string('status', 15); // diajukan|terverifikasi|terbit|ditolak
            $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diajukan_pada');
            $table->foreignId('keuangan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('keuangan_pada')->nullable();
            $table->foreignId('akademik_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('akademik_pada')->nullable();
            $table->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disetujui_pada')->nullable();
            $table->foreignId('ditolak_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ditolak_pada')->nullable();
            $table->string('alasan_tolak', 500)->nullable();
            $table->string('catatan', 500)->nullable();
            $table->json('data_arab')->nullable(); // {nama_ayah, tempat_lahir} diisi verifikator akademik
            $table->foreignId('ijazah_id')->nullable()->constrained('ijazah');
            $pembuat($table);
            $table->index(['unit_id', 'status']);
        });

        Schema::create('ijazah_clearance', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ijazah_pengajuan_id')->constrained('ijazah_pengajuan');
            $table->string('syarat', 20);
            $table->boolean('terpenuhi');
            $table->unsignedBigInteger('nominal')->default(0); // rupiah
            $table->json('rincian')->nullable();
            $table->string('dispensasi_alasan', 500)->nullable();
            $table->foreignId('dispensasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispensasi_pada')->nullable();
            $table->unsignedBigInteger('dispensasi_nominal')->nullable();
            $pembuat($table);
            $table->unique(['ijazah_pengajuan_id', 'syarat']);
        });
    }

    public function down(): void
    {
        foreach (['ijazah_clearance', 'ijazah_pengajuan', 'ijazah', 'alumni_berkas', 'pengaturan_ijazah', 'nilai_ujian_sekolah', 'transkrip'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

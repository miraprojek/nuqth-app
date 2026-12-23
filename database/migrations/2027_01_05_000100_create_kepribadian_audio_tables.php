<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12E-3 (D-201, D-203): rekaman suara setoran dan Laporan Kepribadian. Semuanya aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('setoran_audio', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('setoran_hafalan_id')->constrained('setoran_hafalan');
            $table->foreignId('unit_id')->constrained();
            $table->string('path'); // disk `local`
            $table->string('mime', 40);
            $table->unsignedInteger('ukuran'); // byte
            $table->unsignedSmallInteger('durasi_detik')->nullable();
            $table->char('sha256', 64);
            $table->foreignId('direkam_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('direkam_at');
            $table->string('alasan_hapus', 200)->nullable();
            $pembuat($table);
            $table->softDeletes();
            $table->index(['setoran_hafalan_id', 'deleted_at']);
        });

        Schema::create('laporan_kepribadian', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->foreignId('kelas_id')->nullable()->constrained('kelas')->nullOnDelete();
            $table->string('status', 10)->default('draf'); // draf|terbit
            $table->text('catatan_musyrif')->nullable();
            $table->text('catatan_wali_kelas')->nullable();
            $table->text('catatan_talenta')->nullable();
            $table->text('amanah')->nullable();
            $table->json('data')->nullable(); // isi yang dibekukan saat terbit
            $table->dateTime('diterbitkan_at')->nullable();
            $table->foreignId('diterbitkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dokumen_verifikasi_id')->nullable()->constrained('dokumen_verifikasi')->nullOnDelete();
            $pembuat($table);
            $table->softDeletes();
            $table->unique(['unit_id', 'santri_id', 'tahun_ajaran_id', 'semester'], 'laporan_kepribadian_periode_unique');
            $table->index(['kelas_id', 'semester', 'status']);
        });

        Schema::create('laporan_kepribadian_cetak', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->unsignedTinyInteger('semester');
            $table->string('status', 10)->default('antre'); // antre|proses|selesai|gagal
            $table->unsignedSmallInteger('jumlah')->default(0);
            $table->unsignedInteger('durasi_ms')->nullable();
            $table->string('path')->nullable();
            $table->text('galat')->nullable();
            $table->dateTime('mulai_pada')->nullable();
            $table->dateTime('selesai_pada')->nullable();
            $pembuat($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_kepribadian_cetak');
        Schema::dropIfExists('laporan_kepribadian');
        Schema::dropIfExists('setoran_audio');
    }
};

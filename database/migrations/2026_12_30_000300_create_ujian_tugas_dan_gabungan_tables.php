<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12C-2 (D-156, D-158): pembagian tugas event dan nilai gabungan Lisan + Tulis + CBT. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('ujian_tugas', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->string('nama', 100);
            $table->string('keterangan', 200)->nullable();
            $table->json('kebutuhan'); // {tanggal: jumlah orang}
            $table->char('jk', 1)->nullable(); // L|P; null = bebas
            $table->boolean('boleh_rangkap')->default(false);
            $table->unsignedSmallInteger('urutan')->default(0);
            $pembuat($table);
            $table->unique(['ujian_event_id', 'nama']);
        });

        Schema::create('ujian_tugas_petugas', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_tugas_id')->constrained('ujian_tugas')->cascadeOnDelete();
            $table->date('tanggal');
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai'); // tepat satu dari tiga: pegawai, santri, nama lain
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->string('nama_lain', 100)->nullable();
            $table->boolean('otomatis')->default(false);
            $pembuat($table);
            $table->unique(['ujian_tugas_id', 'tanggal', 'pegawai_id'], 'utp_pegawai_unik');
            $table->unique(['ujian_tugas_id', 'tanggal', 'santri_id'], 'utp_santri_unik');
        });

        // Rincian per moda disimpan karena Rapor 2 Versi (12D) menampilkan lisan dan tulis terpisah.
        Schema::create('ujian_nilai_gabungan', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('mapel_kelas_id')->constrained('mapel_kelas');
            $table->foreignId('komponen_nilai_id')->constrained('komponen_nilai');
            $table->decimal('tulis', 5, 2)->nullable();
            $table->decimal('lisan', 5, 2)->nullable();
            $table->decimal('cbt', 5, 2)->nullable();
            $table->decimal('gabungan', 5, 2);
            $table->json('bobot'); // salinan bobot yang benar-benar dipakai
            $table->dateTime('disinkron_pada');
            $pembuat($table);
            $table->unique(['ujian_event_id', 'santri_id', 'mapel_kelas_id'], 'ung_unik');
        });
    }

    public function down(): void
    {
        foreach (['ujian_nilai_gabungan', 'ujian_tugas_petugas', 'ujian_tugas'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

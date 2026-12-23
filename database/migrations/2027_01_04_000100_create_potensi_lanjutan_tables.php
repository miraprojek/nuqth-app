<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12E-2 (D-194): persetujuan wali, norma penalaran, IQ eksternal terenkripsi, dan profil terpadu. Semuanya aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        };

        Schema::create('potensi_persetujuan', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('wali_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('cakupan'); // EQ|SQ|IQ|PENALARAN
            $table->boolean('disetujui');
            $table->string('cara', 20); // APLIKASI|FORMULIR_KERTAS
            $table->string('bukti_path')->nullable(); // disk `local`
            $table->dateTime('disetujui_at')->nullable();
            $table->dateTime('dicabut_at')->nullable();
            $table->string('alasan_cabut', 200)->nullable();
            $pembuat($table);
            $table->index(['santri_id', 'dicabut_at']);
        });

        Schema::create('potensi_norma', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('instrumen_id')->constrained('potensi_instrumen');
            $table->string('kelompok', 40); // SMP-7, TMI-1
            $table->unsignedSmallInteger('skor_mentah');
            $table->decimal('persentil', 5, 2);
            $table->unsignedInteger('n_sampel');
            $table->dateTime('dibuat_at');
            $pembuat($table);
            $table->unique(['unit_id', 'instrumen_id', 'kelompok', 'skor_mentah'], 'potensi_norma_unik');
        });

        // Kolom ber-cast `encrypted` memakai text karena sandinya jauh lebih panjang dari isinya.
        Schema::create('potensi_iq_eksternal', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal_tes');
            $table->string('alat_tes', 120);
            $table->string('skala_skor', 60)->nullable();
            $table->text('skor_iq_enc');
            $table->text('klasifikasi'); // terenkripsi; disalin apa adanya dari laporan
            $table->text('aspek')->nullable(); // terenkripsi (JSON)
            $table->text('rekomendasi_psikolog')->nullable(); // terenkripsi
            $table->string('psikolog_nama', 150);
            $table->string('psikolog_sipp', 60)->nullable();
            $table->string('lembaga', 150)->nullable();
            $table->string('lampiran_path'); // PDF terenkripsi di disk `local`
            $table->text('ringkasan_untuk_wali_kelas')->nullable();
            $table->foreignId('diinput_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diverifikasi_at')->nullable();
            $pembuat($table);
            $table->index(['santri_id', 'diverifikasi_at']);
        });

        Schema::create('potensi_profil', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            foreach (['hasil_km_id', 'hasil_eq_id', 'hasil_sq_id', 'hasil_penalaran_id'] as $kolom) {
                $table->foreignId($kolom)->nullable()->constrained('potensi_hasil');
            }
            $table->foreignId('iq_eksternal_id')->nullable()->constrained('potensi_iq_eksternal');
            $table->json('ringkasan'); // §B7, tanpa angka atau klasifikasi IQ
            $table->json('narasi_terpadu');
            $table->string('status', 12)->default('DRAF'); // DRAF|DISETUJUI_BK
            $table->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('disetujui_at')->nullable();
            $table->foreignId('dokumen_verifikasi_id')->nullable()->constrained('dokumen_verifikasi');
            $pembuat($table);
            $table->unique(['unit_id', 'santri_id', 'tahun_ajaran_id', 'semester'], 'potensi_profil_unik');
        });
    }

    public function down(): void
    {
        foreach (['profil', 'iq_eksternal', 'norma', 'persetujuan'] as $t) {
            Schema::dropIfExists("potensi_{$t}");
        }
    }
};

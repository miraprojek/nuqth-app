<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12B (D-140, D-141): master silabus, pemetaan kelas intensif, dan RPP / I'dad Tadris. */
    public function up(): void
    {
        Schema::create('silabus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units');
            $table->foreignId('mapel_id')->constrained('mapel')->cascadeOnDelete();
            $table->string('tahun_ajaran', 9); // nama periode (setara lintas unit)
            $table->string('jalur', 10); // biasa|intensif|formal
            $table->unsignedTinyInteger('tingkat');
            $table->unsignedTinyInteger('tingkat_akhir'); // = tingkat, kecuali CP formal yang berlaku satu fase
            $table->text('tujuan_pembelajaran')->nullable();
            $table->text('kitab_pegangan')->nullable();
            $table->unsignedSmallInteger('bobot_sks')->nullable(); // null = belum diisi, 0 = terintegrasi
            $table->unsignedSmallInteger('hishoh_per_pekan')->nullable(); // null = dihitung dari jadwal
            $table->unsignedSmallInteger('target_pertemuan_ganjil')->nullable(); // null = hishoh × pekan efektif
            $table->unsignedSmallInteger('target_pertemuan_genap')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['mapel_id', 'tahun_ajaran', 'jalur', 'tingkat']);
        });

        Schema::create('silabus_butir', function (Blueprint $table) {
            $table->id();
            $table->foreignId('silabus_id')->constrained('silabus')->cascadeOnDelete();
            $table->unsignedTinyInteger('semester')->nullable(); // null = sepanjang tahun/fase
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->string('cabang_ilmu', 100)->nullable();
            $table->text('materi');
            $table->timestamps();
            $table->softDeletes(); // dirujuk jurnal & rencana ajar
            $table->index(['silabus_id', 'semester', 'urutan']);
        });

        Schema::create('silabus_pemetaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mapel_id')->constrained('mapel')->cascadeOnDelete();
            $table->string('tahun_ajaran', 9);
            $table->unsignedTinyInteger('tingkat'); // tingkat kelas intensif: 1, 3, 6
            $table->unsignedTinyInteger('semester');
            $table->foreignId('silabus_id')->constrained('silabus')->cascadeOnDelete();
            $table->unsignedTinyInteger('semester_sumber')->nullable(); // null = seluruh materi (Ganjil + Genap)
            $table->unsignedTinyInteger('urutan')->default(0);
            $table->string('catatan', 200)->nullable();
            $table->timestamps();
            $table->index(['mapel_id', 'tahun_ajaran', 'tingkat', 'semester'], 'silabus_pemetaan_kelas_idx');
        });

        Schema::create('rencana_ajar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mapel_kelas_id')->constrained('mapel_kelas')->cascadeOnDelete();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete(); // penyusun
            $table->string('jenis', 6); // rpp|idad
            $table->unsignedTinyInteger('semester');
            $table->string('judul', 200);
            $table->unsignedTinyInteger('jumlah_pertemuan')->default(1);
            $table->json('isi');
            $table->string('status', 12)->default('draf'); // draf|diajukan|disetujui|dikembalikan
            $table->dateTime('diajukan_pada')->nullable();
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diputuskan_pada')->nullable();
            $table->string('catatan_keputusan', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['kelas_id', 'semester', 'status']);
        });

        Schema::create('rencana_ajar_butir', function (Blueprint $table) {
            $table->foreignId('rencana_ajar_id')->constrained('rencana_ajar')->cascadeOnDelete();
            $table->foreignId('silabus_butir_id')->constrained('silabus_butir')->cascadeOnDelete();
            $table->primary(['rencana_ajar_id', 'silabus_butir_id']);
        });
    }

    public function down(): void
    {
        foreach (['rencana_ajar_butir', 'rencana_ajar', 'silabus_pemetaan', 'silabus_butir', 'silabus'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

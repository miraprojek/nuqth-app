<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12C-2 (D-153…D-155): ujian lisan (syafahi). Rotasi Latin square = baris majelis, tanpa tabel rotasi kedua. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('ujian_lisan_template', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = semua unit
            $table->string('nama', 120);
            $table->char('bahasa', 2)->default('id'); // ar|en|id (bahasa blangko)
            $table->unsignedTinyInteger('skala_min')->default(3);
            $table->unsignedTinyInteger('skala_maks')->default(8);
            $table->json('aspek'); // [{kode, nama, nama_arab}]
            $table->json('predikat')->nullable(); // [{min, nama, nama_arab}] pada skala 0–10
            $table->boolean('is_aktif')->default(true);
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('ujian_lisan_pos', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->foreignId('mapel_id')->constrained('mapel');
            $table->char('jk', 1); // L|P
            $table->string('kode', 12);
            $table->foreignId('ruang_id')->nullable()->constrained('ruang')->nullOnDelete();
            $table->unsignedTinyInteger('maks_penguji')->default(2); // 1–3
            $table->unsignedTinyInteger('menit')->default(10); // per giliran
            $table->unsignedTinyInteger('per_giliran')->default(1); // 1–3 peserta
            $table->foreignId('ujian_lisan_template_id')->constrained('ujian_lisan_template');
            $table->json('template_json'); // salinan saat pos disimpan, agar perubahan template tidak mengubah nilai lama
            $table->unsignedSmallInteger('urutan')->default(0);
            $pembuat($table);
            $table->unique(['ujian_event_id', 'kode']);
            $table->unique(['ujian_event_id', 'mapel_id', 'jk']);
        });

        Schema::create('ujian_lisan_kelompok', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->char('jk', 1);
            $table->string('nama', 40);
            $table->unsignedSmallInteger('urutan')->default(0);
            $pembuat($table);
            $table->unique(['ujian_event_id', 'nama']);
        });

        Schema::table('ujian_event_peserta', function (Blueprint $table) {
            $table->foreignId('lisan_kelompok_id')->nullable()->after('kursi')->constrained('ujian_lisan_kelompok')->nullOnDelete();
            $table->unsignedSmallInteger('lisan_urutan')->nullable()->after('lisan_kelompok_id');
        });

        Schema::create('ujian_lisan_majelis', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->foreignId('ujian_lisan_pos_id')->constrained('ujian_lisan_pos')->cascadeOnDelete();
            $table->foreignId('ujian_lisan_kelompok_id')->constrained('ujian_lisan_kelompok')->cascadeOnDelete();
            $table->date('tanggal');
            $table->unsignedTinyInteger('sesi_ke');
            $table->dateTime('mulai');
            $table->dateTime('selesai');
            $table->dateTime('final_pada')->nullable();
            $table->foreignId('final_oleh')->nullable()->constrained('users')->nullOnDelete();
            $pembuat($table);
            $table->unique(['ujian_lisan_pos_id', 'tanggal', 'sesi_ke'], 'ulm_pos_unik');
            $table->unique(['ujian_lisan_kelompok_id', 'ujian_lisan_pos_id'], 'ulm_kelompok_pos_unik');
            $table->unique(['ujian_lisan_kelompok_id', 'tanggal', 'sesi_ke'], 'ulm_kelompok_unik');
        });

        Schema::create('ujian_lisan_penguji', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_lisan_pos_id')->constrained('ujian_lisan_pos')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('peran', 8); // ketua|anggota
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai'); // salah satu: pegawai atau santri senior
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->json('aspek_kode')->nullable(); // null = semua aspek
            $table->dateTime('hadir_pada')->nullable();
            $pembuat($table);
            $table->unique(['ujian_lisan_pos_id', 'tanggal', 'pegawai_id'], 'ulp_pegawai_unik');
            $table->unique(['ujian_lisan_pos_id', 'tanggal', 'santri_id'], 'ulp_santri_unik');
        });

        Schema::create('ujian_lisan_giliran', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_lisan_majelis_id')->constrained('ujian_lisan_majelis')->cascadeOnDelete();
            $table->foreignId('ujian_event_peserta_id')->constrained('ujian_event_peserta')->cascadeOnDelete();
            $table->unsignedSmallInteger('nomor'); // nomor giliran; 1–3 peserta bisa berbagi nomor
            $table->unsignedInteger('posisi'); // urutan antrean, berubah saat antre ulang
            $table->dateTime('jam_rencana')->nullable();
            $table->string('status', 12)->default('menunggu'); // menunggu|dipanggil|berlangsung|selesai|dilewati
            $table->dateTime('dipanggil_pada')->nullable();
            $table->dateTime('mulai_pada')->nullable();
            $table->dateTime('selesai_pada')->nullable();
            $table->string('kehadiran', 10)->nullable(); // hadir|izin|sakit|alpa
            $table->decimal('koreksi_ketua', 4, 1)->nullable();
            $table->string('alasan_koreksi', 200)->nullable();
            $table->decimal('nilai_skala', 4, 1)->nullable(); // rata-rata aspek, 1 desimal
            $table->decimal('nilai', 5, 2)->nullable(); // 0–100 = skala × 10
            $table->string('catatan', 300)->nullable();
            $table->dateTime('dikirim_ke_nilai_pada')->nullable();
            $pembuat($table);
            $table->unique(['ujian_lisan_majelis_id', 'ujian_event_peserta_id'], 'ulg_unik');
            $table->index(['ujian_lisan_majelis_id', 'status', 'posisi'], 'ulg_antrean');
        });

        Schema::create('ujian_lisan_nilai', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_lisan_giliran_id')->constrained('ujian_lisan_giliran')->cascadeOnDelete();
            $table->foreignId('ujian_lisan_penguji_id')->constrained('ujian_lisan_penguji');
            $table->string('aspek_kode', 20);
            $table->decimal('nilai', 4, 1);
            $pembuat($table);
            $table->unique(['ujian_lisan_giliran_id', 'ujian_lisan_penguji_id', 'aspek_kode'], 'uln_unik');
        });

        // Insiden berlaku untuk tulis (ruang-sesi) dan lisan (majelis).
        Schema::create('ujian_insiden', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->foreignId('ujian_ruang_sesi_id')->nullable()->constrained('ujian_ruang_sesi')->nullOnDelete();
            $table->foreignId('ujian_lisan_majelis_id')->nullable()->constrained('ujian_lisan_majelis')->nullOnDelete();
            $table->foreignId('ujian_event_peserta_id')->nullable()->constrained('ujian_event_peserta')->nullOnDelete();
            $table->string('jenis', 20); // kecurangan|kesehatan|naskah|teknis|ketertiban|lain
            $table->string('tingkat', 8); // ringan|sedang|berat
            $table->string('kronologi', 1000);
            $table->string('tindakan', 500)->nullable();
            $table->boolean('selesai')->default(false);
            $table->dateTime('pada');
            $pembuat($table);
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        foreach (['ujian_insiden', 'ujian_lisan_nilai', 'ujian_lisan_giliran', 'ujian_lisan_penguji', 'ujian_lisan_majelis'] as $tabel) {
            Schema::dropIfExists($tabel);
        }

        Schema::table('ujian_event_peserta', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lisan_kelompok_id');
            $table->dropColumn('lisan_urutan');
        });

        foreach (['ujian_lisan_kelompok', 'ujian_lisan_pos', 'ujian_lisan_template'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

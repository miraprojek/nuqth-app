<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lanjutan 12D-2 (D-186, D-187): Ujian Niha'i dan Ujian Praktik kelas akhir Pondok. Semuanya aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        };

        // Indeks baru dibuat lebih dulu: MySQL memakai indeks unik lama untuk foreign key santri_id.
        Schema::table('nilai_ujian_sekolah', function (Blueprint $table) {
            $table->string('jalur', 20)->default('formal')->after('unit_id'); // formal = Ujian Sekolah, pondok_tmi = Ujian Niha'i
            $table->unique(['santri_id', 'mapel_id', 'tahun_ajaran_id', 'jalur'], 'nus_santri_mapel_ta_jalur');
        });
        Schema::table('nilai_ujian_sekolah', fn (Blueprint $table) => $table->dropUnique('nus_santri_mapel_ta'));

        Schema::table('pengaturan_ijazah', function (Blueprint $table) {
            $table->string('mode_nihai', 20)->default('kolom')->after('bobot_rapor'); // kolom|semester_akhir
            $table->unsignedTinyInteger('bobot_rapor_nihai')->default(60)->after('mode_nihai'); // 0 = 100% Niha'i
            $table->boolean('wajib_nihai')->default(false)->after('syarat');
            $table->boolean('wajib_praktik')->default(false)->after('wajib_nihai');
        });

        Schema::create('komponen_ujian_praktik', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->string('kode', 20);
            $table->string('nama_id', 100);
            $table->string('nama_ar', 100)->nullable();
            $table->string('nama_en', 100)->nullable();
            $table->unsignedTinyInteger('kkm')->default(70);
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->boolean('aktif')->default(true);
            $table->boolean('wajib_lulus')->default(true);
            $table->boolean('masuk_kumulatif')->default(true);
            $pembuat($table);
            $table->unique(['unit_id', 'kode']);
        });

        Schema::create('nilai_ujian_praktik', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('komponen_id')->constrained('komponen_ujian_praktik');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->decimal('nilai', 5, 2)->nullable(); // null = belum diuji
            $table->string('catatan', 255)->nullable();
            $table->string('sumber', 10)->default('manual'); // manual|event
            $table->foreignId('ujian_event_id')->nullable()->constrained('ujian_event');
            $pembuat($table);
            $table->unique(['santri_id', 'komponen_id', 'tahun_ajaran_id'], 'nup_santri_komponen_ta');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nilai_ujian_praktik');
        Schema::dropIfExists('komponen_ujian_praktik');
        Schema::table('pengaturan_ijazah', fn (Blueprint $table) => $table->dropColumn(['mode_nihai', 'bobot_rapor_nihai', 'wajib_nihai', 'wajib_praktik']));
        // Gagal bila satu mapel sudah bernilai di dua jalur; itu disengaja supaya nilai tidak hilang diam-diam.
        Schema::table('nilai_ujian_sekolah', fn (Blueprint $table) => $table->unique(['santri_id', 'mapel_id', 'tahun_ajaran_id'], 'nus_santri_mapel_ta'));
        Schema::table('nilai_ujian_sekolah', function (Blueprint $table) {
            $table->dropUnique('nus_santri_mapel_ta_jalur');
            $table->dropColumn('jalur');
        });
    }
};

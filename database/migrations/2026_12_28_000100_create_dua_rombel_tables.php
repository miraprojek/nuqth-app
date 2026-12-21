<?php

use App\Enums\Jenjang;
use App\Enums\KelompokMapel;
use App\Enums\RumpunMapel;
use App\Enums\TipeRombel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tahap 12B (D-135): dua rombel murni per santri. Pivot santri–rombel tetap `kelas_santri`; satu baris
     * aktif per santri menjadi satu baris aktif per santri PER TIPE rombel. `santri.kelas_id` tetap rombel utama.
     */
    public function up(): void
    {
        Schema::create('bidang_studi', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 120);
            $table->string('nama_arab', 120)->nullable();
            $table->string('jalur', 12); // pondok_tmi|formal
            $table->string('fase', 20)->nullable(); // Kurikulum Merdeka: Fase D, Fase E–F
            $table->unsignedSmallInteger('sks_biasa')->nullable();
            $table->unsignedSmallInteger('sks_intensif')->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('kelas', function (Blueprint $table) {
            $table->string('tipe_rombel', 12)->default('formal')->after('nama');
            $table->string('program', 10)->nullable()->after('tipe_rombel'); // biasa|intensif, hanya rombel pondok
            $table->index(['tahun_ajaran_id', 'tipe_rombel']);
        });

        Schema::table('mapel', function (Blueprint $table) {
            $table->string('rumpun', 20)->default('umum_terintegrasi')->after('kelompok');
            $table->boolean('is_kokurikuler')->default(false)->after('rumpun'); // P5
            $table->foreignId('bidang_studi_id')->nullable()->after('is_kokurikuler')->constrained('bidang_studi')->nullOnDelete();
            $table->unsignedSmallInteger('bobot_sks')->nullable()->after('bidang_studi_id'); // null = belum diisi, 0 = terintegrasi
            $table->index(['unit_id', 'rumpun']);
        });

        Schema::table('kelas_santri', function (Blueprint $table) {
            $table->string('tipe_rombel', 12)->default('formal')->after('tahun_ajaran_id');
        });

        $this->isiDataLama();

        // Tanpa bawaan: baris baru wajib menyebut tipenya (diisi hook model), agar tidak salah tipe diam-diam.
        Schema::table('kelas', fn (Blueprint $table) => $table->string('tipe_rombel', 12)->change());
        Schema::table('mapel', fn (Blueprint $table) => $table->string('rumpun', 20)->change());
        Schema::table('kelas_santri', fn (Blueprint $table) => $table->string('tipe_rombel', 12)->change());

        Schema::table('kelas_santri', function (Blueprint $table) {
            $table->unique(['aktif_santri_id', 'tipe_rombel'], 'kelas_santri_aktif_tipe_unik');
            $table->dropUnique(['aktif_santri_id']);
        });
    }

    private function isiDataLama(): void
    {
        foreach (DB::table('units')->get(['id', 'jenjang']) as $unit) {
            $jenjang = Jenjang::tryFrom((string) $unit->jenjang);
            $tipe = TipeRombel::bawaan($jenjang);

            DB::table('kelas')->where('unit_id', $unit->id)->update([
                'tipe_rombel' => $tipe->value,
                'program' => $tipe === TipeRombel::PondokTmi ? 'biasa' : null,
            ]);

            foreach (DB::table('mapel')->where('unit_id', $unit->id)->get(['id', 'nama', 'kelompok']) as $m) {
                DB::table('mapel')->where('id', $m->id)->update([
                    'rumpun' => RumpunMapel::bawaan($jenjang, KelompokMapel::from((string) $m->kelompok), (string) $m->nama)->value,
                ]);
            }
        }

        DB::table('kelas_santri')->whereIn('kelas_id', DB::table('kelas')->where('tipe_rombel', TipeRombel::PondokTmi->value)->select('id'))
            ->update(['tipe_rombel' => TipeRombel::PondokTmi->value]);
    }

    public function down(): void
    {
        $ganda = DB::query()->fromSub(DB::table('kelas_santri')->where('status', 'aktif')->groupBy('santri_id')->havingRaw('count(*) > 1')->select('santri_id'), 'g')->count();

        if ($ganda > 0) {
            throw new RuntimeException("Tidak dapat dibatalkan: {$ganda} santri aktif di dua rombel. Tutup salah satu rombelnya lebih dulu.");
        }

        Schema::table('kelas_santri', function (Blueprint $table) {
            $table->unique('aktif_santri_id');
            $table->dropUnique('kelas_santri_aktif_tipe_unik');
            $table->dropColumn('tipe_rombel');
        });
        Schema::table('mapel', function (Blueprint $table) {
            $table->dropForeign(['bidang_studi_id']);
            $table->dropIndex(['unit_id', 'rumpun']);
            $table->dropColumn(['rumpun', 'is_kokurikuler', 'bidang_studi_id', 'bobot_sks']);
        });
        Schema::table('kelas', function (Blueprint $table) {
            $table->dropIndex(['tahun_ajaran_id', 'tipe_rombel']);
            $table->dropColumn(['tipe_rombel', 'program']);
        });
        Schema::dropIfExists('bidang_studi');
    }
};

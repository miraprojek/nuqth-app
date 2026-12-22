<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12D-1 (D-166…D-170): kolom aditif untuk KHS berbobot, EWS, rapor 3 bahasa, Kurikulum Merdeka, PKL. */
    public function up(): void
    {
        Schema::table('pengaturan_rapor', function (Blueprint $table) {
            $table->json('khs_bobot')->nullable();      // {ph, nk, asts, asas} total 100
            $table->json('khs_pemetaan')->nullable();   // {ph: [kode...], nk: [...], asts: [...], asas: [...]}
            $table->json('ews_aturan')->nullable();     // {turun, mapel_bawah, alpa}
            $table->string('nama_inggris_lembaga', 150)->nullable();
        });

        Schema::table('penilaian', function (Blueprint $table) {
            $table->json('khs')->nullable(); // snapshot bobot & pemetaan KHS saat final (rombel pondok_tmi)
        });

        Schema::table('units', function (Blueprint $table) {
            $table->json('identitas')->nullable(); // nss, kode_pos, desa, kecamatan, kabupaten, provinsi, telepon, email, website
        });

        Schema::table('kelas', function (Blueprint $table) {
            $table->string('program_keahlian', 120)->nullable();
            $table->string('konsentrasi_keahlian', 120)->nullable();
            $table->string('fase', 2)->nullable();
        });

        Schema::table('santri', function (Blueprint $table) {
            $table->string('nama_arab', 150)->nullable();
            $table->string('agama', 20)->nullable();
            $table->string('status_keluarga', 30)->nullable();
        });

        Schema::table('mapel', function (Blueprint $table) {
            $table->string('nama_inggris', 150)->nullable();
        });

        Schema::table('bidang_studi', function (Blueprint $table) {
            $table->string('nama_inggris', 150)->nullable();
        });

        Schema::table('rapor', function (Blueprint $table) {
            $table->json('kepribadian')->nullable();    // {akhlak, kedisiplinan, kerajinan, kebersihan}
            $table->json('catatan_bahasa')->nullable(); // {ar, en}
            $table->json('capaian')->nullable();        // {mapel_id: teks}
            $table->json('kokurikuler')->nullable();    // list P5
            $table->json('pkl')->nullable();            // list {mitra, lokasi, bulan, keterangan}
            $table->timestamp('asts_diterbitkan_pada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rapor', fn (Blueprint $t) => $t->dropColumn(['kepribadian', 'catatan_bahasa', 'capaian', 'kokurikuler', 'pkl', 'asts_diterbitkan_pada']));
        Schema::table('bidang_studi', fn (Blueprint $t) => $t->dropColumn('nama_inggris'));
        Schema::table('mapel', fn (Blueprint $t) => $t->dropColumn('nama_inggris'));
        Schema::table('santri', fn (Blueprint $t) => $t->dropColumn(['nama_arab', 'agama', 'status_keluarga']));
        Schema::table('kelas', fn (Blueprint $t) => $t->dropColumn(['program_keahlian', 'konsentrasi_keahlian', 'fase']));
        Schema::table('units', fn (Blueprint $t) => $t->dropColumn('identitas'));
        Schema::table('penilaian', fn (Blueprint $t) => $t->dropColumn('khs'));
        Schema::table('pengaturan_rapor', fn (Blueprint $t) => $t->dropColumn(['khs_bobot', 'khs_pemetaan', 'ews_aturan', 'nama_inggris_lembaga']));
    }
};

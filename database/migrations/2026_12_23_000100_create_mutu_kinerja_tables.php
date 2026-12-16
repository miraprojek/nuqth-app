<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §6.8 Kinerja Ustadz, §6.9 Mutu & Manajemen Pondok, §8.2 Rapor Pondok (Fase 9).
     */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        // Survei bertanda bidang mutu: sumber indikator Rapor Pondok (§8.2).
        Schema::table('survei', function (Blueprint $table) {
            $table->string('kategori_mutu', 24)->nullable()->after('anonim'); // rasa_aman|kualitas_pembelajaran|kebinekaan
            $table->index(['kategori_mutu', 'status']);
        });

        // ── Kinerja Ustadz (§6.8) ─────────────────────────────────────
        Schema::create('supervisi_instrumen', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = semua unit
            $table->string('nama', 150);
            $table->string('jenis', 20)->default('pembelajaran'); // pembelajaran|administrasi|kepribadian
            $table->json('butir'); // [{kode, aspek, bobot}], skor tiap butir 1–4
            $table->boolean('is_aktif')->default(true);
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('supervisi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->foreignId('supervisi_instrumen_id')->constrained('supervisi_instrumen');
            $table->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('kelas_id')->nullable()->constrained('kelas')->nullOnDelete();
            $table->foreignId('mapel_kelas_id')->nullable()->constrained('mapel_kelas')->nullOnDelete();
            $table->date('tanggal');
            $table->string('status', 12)->default('terjadwal'); // terjadwal|selesai|batal
            $table->json('skor')->nullable(); // kode butir => 1–4
            $table->decimal('nilai', 5, 2)->nullable(); // 0–100, dihitung dari skor berbobot
            $table->text('catatan')->nullable();
            $table->text('tindak_lanjut')->nullable();
            $table->timestamp('selesai_pada')->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['pegawai_id', 'status']);
            $table->index(['status', 'tanggal']);
        });

        Schema::create('administrasi_ustadz', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran');
            $table->unsignedTinyInteger('semester');
            $table->string('butir', 30); // kunci perangkat ajar, mis. modul_ajar|prota|prosem|kktp|program_remedial
            $table->string('status', 12)->default('diunggah'); // diunggah|diverifikasi|ditolak
            $table->string('berkas', 255)->nullable(); // disk privat
            $table->string('tautan', 255)->nullable();
            $table->string('catatan', 255)->nullable();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diverifikasi_pada')->nullable();
            $pembuat($table);

            $table->unique(['pegawai_id', 'tahun_ajaran_id', 'semester', 'butir'], 'administrasi_ustadz_unik');
            $table->index('status');
        });

        Schema::create('penilaian_kinerja', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->string('jenis', 4); // pkg|pkks
            $table->unsignedSmallInteger('tahun');
            $table->json('kompetensi'); // nama kompetensi => skor 1–4
            $table->decimal('nilai', 5, 2); // 0–100
            $table->string('predikat', 20);
            $table->text('catatan')->nullable();
            $table->foreignId('penilai_id')->nullable()->constrained('users')->nullOnDelete();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['pegawai_id', 'tahun']);
        });

        Schema::create('portofolio_pegawai', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->string('jenis', 20); // pelatihan|karya|prestasi|sertifikat|publikasi|lainnya
            $table->string('judul', 191);
            $table->date('tanggal')->nullable();
            $table->string('penyelenggara', 150)->nullable();
            $table->string('berkas', 255)->nullable();
            $table->string('keterangan', 500)->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['pegawai_id', 'jenis']);
        });

        Schema::create('tugas_tambahan', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('tugas', 150); // mis. Pembina OSIS, Kepala Laboratorium
            $table->string('nomor_sk', 100)->nullable();
            $table->date('mulai');
            $table->date('selesai')->nullable();
            $table->unsignedTinyInteger('jam_ekuivalen')->default(0); // jam/minggu
            $table->string('keterangan', 255)->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['pegawai_id', 'mulai']);
        });

        // ── Mutu & Manajemen Pondok (§6.9) ────────────────────────────
        Schema::create('struktur_organisasi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = yayasan/pondok
            $table->string('jabatan', 150);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nama_pejabat', 150)->nullable(); // bila pejabat tidak punya akun
            $table->foreignId('atasan_id')->nullable()->constrained('struktur_organisasi')->nullOnDelete();
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->string('nomor_sk', 100)->nullable();
            $table->date('mulai')->nullable();
            $table->date('selesai')->nullable();
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('rkt_program', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->unsignedSmallInteger('tahun');
            $table->string('bidang', 20); // kurikulum|kesiswaan|sarpras|humas|keuangan|sdm|mutu
            $table->string('nama', 191);
            $table->string('indikator', 500)->nullable(); // indikator keberhasilan
            $table->foreignId('pj_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('anggaran')->default(0); // rupiah
            $table->unsignedBigInteger('realisasi')->default(0); // rupiah
            $table->date('mulai')->nullable();
            $table->date('selesai')->nullable();
            $table->unsignedTinyInteger('progres')->default(0); // 0–100
            $table->string('status', 12)->default('rencana'); // rencana|berjalan|selesai|tertunda|batal
            $table->string('catatan', 500)->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['tahun', 'bidang']);
        });

        Schema::create('dokumen_resmi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('jenis', 12); // sk|sop|kebijakan|pedoman|laporan|akreditasi|lainnya
            $table->string('nomor', 100)->nullable();
            $table->string('judul', 191);
            $table->date('tanggal')->nullable();
            $table->text('isi_teks')->nullable(); // ringkasan/isi untuk pencarian teks penuh
            $table->string('kata_kunci', 255)->nullable();
            $table->string('berkas', 255)->nullable(); // disk privat
            $table->boolean('rahasia')->default(false);
            $pembuat($table);
            $table->softDeletes();

            $table->index(['jenis', 'tanggal']);
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('dokumen_resmi', function (Blueprint $table) {
                $table->fullText(['judul', 'isi_teks', 'kata_kunci'], 'dokumen_resmi_teks');
            });
        }

        Schema::create('sop', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('kode', 30)->unique();
            $table->string('judul', 191);
            $table->string('bidang', 20);
            $table->foreignId('pemilik_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('versi_berlaku')->nullable();
            $table->string('status', 12)->default('draf'); // draf|berlaku|dicabut
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('sop_versi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('sop_id')->constrained('sop');
            $table->unsignedSmallInteger('versi');
            $table->text('isi'); // langkah-langkah
            $table->string('catatan_perubahan', 500)->nullable();
            $table->date('berlaku_mulai');
            $table->foreignId('disahkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dokumen_resmi_id')->nullable()->constrained('dokumen_resmi')->nullOnDelete();
            $pembuat($table);

            $table->unique(['sop_id', 'versi']);
        });

        Schema::create('akreditasi_butir', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('standar', 100);
            $table->string('kode', 20);
            $table->string('uraian', 500);
            $table->unsignedTinyInteger('bobot')->default(1);
            $table->unsignedTinyInteger('skor')->nullable(); // capaian 1–4 (penilaian mandiri)
            $table->string('catatan', 500)->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->unique(['unit_id', 'kode']);
        });

        Schema::create('akreditasi_bukti', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('akreditasi_butir_id')->constrained('akreditasi_butir');
            $table->foreignId('dokumen_resmi_id')->nullable()->constrained('dokumen_resmi')->nullOnDelete();
            $table->string('keterangan', 255);
            $table->string('tautan', 255)->nullable();
            $pembuat($table);
        });

        Schema::create('spmi_siklus', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->unsignedSmallInteger('tahun');
            $table->string('standar', 191);
            $table->string('target', 500);
            $table->string('tahap', 14)->default('penetapan'); // penetapan|pelaksanaan|evaluasi|pengendalian|peningkatan|selesai
            $table->json('catatan_tahap')->nullable(); // tahap => {catatan, tanggal, oleh}
            $table->string('capaian', 500)->nullable();
            $table->foreignId('pj_user_id')->nullable()->constrained('users')->nullOnDelete();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['tahun', 'tahap']);
        });

        // Riwayat skor Rapor Pondok untuk tren (Evaluasi Mudir).
        Schema::create('rapor_pondok_snapshot', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->date('tanggal');
            $table->string('cakupan', 60)->default('semua'); // semua | daftar id unit
            $table->unsignedTinyInteger('skor')->nullable(); // null bila < 3 bidang cukup data
            $table->unsignedTinyInteger('bidang_cukup');
            $table->json('rincian'); // kunci => {skor, cukup}
            $pembuat($table);

            $table->unique(['tanggal', 'cakupan']);
        });
    }

    public function down(): void
    {
        foreach (['rapor_pondok_snapshot', 'spmi_siklus', 'akreditasi_bukti', 'akreditasi_butir', 'sop_versi', 'sop', 'dokumen_resmi',
            'rkt_program', 'struktur_organisasi', 'tugas_tambahan', 'portofolio_pegawai', 'penilaian_kinerja', 'administrasi_ustadz',
            'supervisi', 'supervisi_instrumen'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::table('survei', function (Blueprint $table) {
            $table->dropIndex(['kategori_mutu', 'status']);
            $table->dropColumn('kategori_mutu');
        });
    }
};

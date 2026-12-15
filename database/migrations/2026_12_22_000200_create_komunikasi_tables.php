<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §6.12 & §7.7 (Fase 8): pengumuman, pesan (chat 1-1 & grup kelas + laporan), pusat bantuan (tiket + KB),
     * surat masuk/disposisi/keluar/template, rapat, survei, e-voting (pemilih_hash anonim), buku tamu.
     */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('pengumuman', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = seluruh yayasan
            $table->string('judul', 150);
            $table->text('isi');
            $table->json('target'); // {peran: [...], unit_ids: [...], kelas_ids: [...], wali: bool}
            $table->json('kanal'); // ["inapp","wa","push","email"]
            $table->timestamp('tayang_mulai')->nullable();
            $table->timestamp('tayang_selesai')->nullable();
            $table->string('status', 15)->default('draf'); // draf|terjadwal|tayang|selesai|dibatalkan
            $table->string('status_wa', 15)->default('belum'); // belum|antre|terkirim|tidak_dikirim
            $table->unsignedInteger('jumlah_penerima')->default(0);
            $table->boolean('tampil_layar')->default(false); // ikut berjalan di Layar Bel/Kiosk
            $table->timestamp('dikirim_pada')->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['status', 'tayang_mulai']);
        });

        Schema::create('pesan_thread', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('jenis', 12); // pribadi|grup_kelas|grup
            $table->string('judul', 150)->nullable();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('kelas_id')->nullable()->constrained('kelas');
            $table->timestamp('terakhir_pada')->nullable();
            $table->boolean('dikunci')->default(false); // hanya moderator yang bisa menulis
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('pesan_anggota', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesan_thread_id')->constrained('pesan_thread')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('peran', 10)->default('anggota'); // pengelola|anggota
            $table->timestamp('terakhir_dibaca')->nullable();
            $table->timestamps();

            $table->unique(['pesan_thread_id', 'user_id']);
        });

        Schema::create('pesan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesan_thread_id')->constrained('pesan_thread')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->text('isi');
            $table->boolean('disembunyikan')->default(false);
            $table->foreignId('disembunyikan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('alasan_sembunyi', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['pesan_thread_id', 'id']);
        });

        Schema::create('pesan_laporan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesan_id')->constrained('pesan')->cascadeOnDelete();
            $table->foreignId('pelapor_id')->constrained('users');
            $table->string('alasan', 255);
            $table->string('status', 12)->default('baru'); // baru|ditindak|diabaikan
            $table->foreignId('ditinjau_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ditinjau_pada')->nullable();
            $table->string('catatan', 255)->nullable();
            $table->timestamps();

            $table->unique(['pesan_id', 'pelapor_id']);
        });

        Schema::create('kb_artikel', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('judul', 191);
            $table->string('slug', 191)->unique();
            $table->string('kategori', 60);
            $table->text('isi');
            $table->string('kata_kunci', 255)->nullable();
            $table->boolean('terbit')->default(true);
            $table->unsignedInteger('dilihat')->default(0);
            $table->unsignedInteger('membantu')->default(0);
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('tiket', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 20)->unique();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('pelapor_id')->constrained('users');
            $table->string('kategori', 60);
            $table->string('judul', 191);
            $table->text('isi');
            $table->string('prioritas', 10)->default('sedang');
            $table->string('status', 12)->default('baru'); // baru|dijawab|diproses|selesai|ditutup
            $table->foreignId('ditugaskan_ke')->nullable()->constrained('users')->nullOnDelete();
            $table->text('ai_jawaban')->nullable();
            $table->boolean('ai_yakin')->nullable();
            $table->string('ai_penyedia', 40)->nullable();
            $table->foreignId('kb_artikel_id')->nullable()->constrained('kb_artikel')->nullOnDelete();
            $table->boolean('ai_membantu')->nullable();
            $table->timestamp('selesai_pada')->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['status', 'created_at']);
        });

        Schema::create('tiket_balasan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tiket_id')->constrained('tiket')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = jawaban AI
            $table->boolean('dari_ai')->default(false);
            $table->boolean('internal')->default(false); // catatan petugas, tidak terlihat pelapor
            $table->text('isi');
            $table->timestamps();
        });

        Schema::create('surat_masuk', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor_agenda', 20)->unique();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('nomor_surat', 100)->nullable();
            $table->date('tanggal_surat')->nullable();
            $table->date('tanggal_terima');
            $table->string('pengirim', 191);
            $table->string('perihal', 255);
            $table->string('sifat', 10)->default('biasa'); // biasa|penting|segera|rahasia
            $table->text('ringkasan')->nullable();
            $table->string('berkas', 255)->nullable(); // disk privat
            $table->string('status', 12)->default('baru'); // baru|didisposisi|selesai
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('disposisi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('surat_masuk_id')->constrained('surat_masuk');
            $table->foreignId('dari_user_id')->constrained('users');
            $table->foreignId('kepada_user_id')->constrained('users');
            $table->string('instruksi', 500);
            $table->date('batas_waktu')->nullable();
            $table->string('status', 12)->default('baru'); // baru|dibaca|selesai
            $table->string('catatan_tindak', 500)->nullable();
            $table->timestamp('selesai_pada')->nullable();
            $pembuat($table);
        });

        Schema::create('surat_template', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('kode', 20)->unique(); // dipakai di nomor: 001/KODE/BULAN/TAHUN
            $table->string('nama', 150);
            $table->string('jenis', 20)->default('umum'); // keterangan_santri|undangan|umum
            $table->string('perihal', 255)->nullable();
            $table->text('isi'); // teks dengan penanda {nama_santri}, {nis}, {kelas}, …
            $table->boolean('aktif')->default(true);
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('surat_keluar', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 60)->nullable()->unique();
            $table->unsignedInteger('urut')->nullable();
            $table->string('kode', 20);
            $table->unsignedSmallInteger('tahun')->nullable();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('surat_template_id')->nullable()->constrained('surat_template')->nullOnDelete();
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->date('tanggal');
            $table->string('tujuan', 191);
            $table->string('perihal', 255);
            $table->text('isi');
            $table->string('penandatangan_nama', 150)->nullable();
            $table->string('penandatangan_jabatan', 150)->nullable();
            $table->string('kode_verifikasi', 20)->nullable()->unique();
            $table->string('status', 12)->default('draf'); // draf|terbit|dibatalkan
            $table->timestamp('terbit_pada')->nullable();
            $table->foreignId('diterbitkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dibatalkan_pada')->nullable();
            $table->string('alasan_batal', 255)->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->unique(['kode', 'tahun', 'urut'], 'surat_keluar_urut_unik');
        });

        Schema::create('rapat', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('judul', 191);
            $table->text('agenda')->nullable();
            $table->dateTime('mulai');
            $table->dateTime('selesai')->nullable();
            $table->string('tempat', 150)->nullable();
            $table->foreignId('pimpinan_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('dijadwalkan'); // dijadwalkan|selesai|dibatalkan
            $table->text('notulen')->nullable();
            $table->foreignId('notulis_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undangan_dikirim_pada')->nullable();
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('rapat_peserta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rapat_id')->constrained('rapat')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->boolean('hadir')->nullable();
            $table->timestamps();

            $table->unique(['rapat_id', 'user_id']);
        });

        Schema::create('rapat_tindak_lanjut', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('rapat_id')->constrained('rapat')->cascadeOnDelete();
            $table->string('uraian', 500);
            $table->foreignId('pj_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('tenggat')->nullable();
            $table->string('status', 12)->default('terbuka'); // terbuka|selesai
            $table->timestamp('selesai_pada')->nullable();
            $pembuat($table);
        });

        Schema::create('survei', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('judul', 191);
            $table->text('deskripsi')->nullable();
            $table->json('target'); // {peran: [...]}
            $table->boolean('anonim')->default(true);
            $table->date('mulai')->nullable();
            $table->date('selesai')->nullable();
            $table->string('status', 12)->default('draf'); // draf|dibuka|ditutup
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('survei_pertanyaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survei_id')->constrained('survei')->cascadeOnDelete();
            $table->unsignedSmallInteger('urutan');
            $table->string('teks', 500);
            $table->string('jenis', 10); // pilihan|ganda|skala|teks
            $table->json('opsi')->nullable();
            $table->boolean('wajib')->default(true);
            $table->timestamps();
        });

        Schema::create('survei_respon', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survei_id')->constrained('survei')->cascadeOnDelete();
            $table->char('responden_hash', 64); // satu orang satu respon; tidak menyimpan identitas bila anonim
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // hanya survei tidak anonim
            $table->date('tanggal');

            $table->unique(['survei_id', 'responden_hash']);
        });

        Schema::create('survei_jawaban', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survei_respon_id')->constrained('survei_respon')->cascadeOnDelete();
            $table->foreignId('survei_pertanyaan_id')->constrained('survei_pertanyaan')->cascadeOnDelete();
            $table->text('nilai');
        });

        Schema::create('evoting', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('judul', 191);
            $table->text('deskripsi')->nullable();
            $table->dateTime('mulai')->nullable();
            $table->dateTime('selesai')->nullable();
            $table->json('cakupan')->nullable(); // {kelas_ids: [...], semua_santri: bool, peran: [...]}
            $table->string('status', 12)->default('draf'); // draf|dibuka|ditutup|dihitung
            $table->text('rahasia')->nullable(); // kunci HMAC pemilih_hash (encrypted) — DIHAPUS setelah dihitung
            $table->json('hasil')->nullable(); // rekap per kandidat saat dihitung
            $table->timestamp('dihitung_pada')->nullable();
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('evoting_kandidat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evoting_id')->constrained('evoting')->cascadeOnDelete();
            $table->unsignedSmallInteger('nomor_urut');
            $table->string('nama', 191);
            $table->text('visi_misi')->nullable();
            $table->foreignId('santri_id')->nullable()->constrained('santri')->nullOnDelete();
            $table->timestamps();

            $table->unique(['evoting_id', 'nomor_urut']);
        });

        // Daftar pemilih: siapa yang BERHAK & SUDAH memilih — tanpa waktu dan tanpa pilihan.
        Schema::create('evoting_pemilih', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evoting_id')->constrained('evoting')->cascadeOnDelete();
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->foreignId('user_id')->nullable()->constrained();
            $table->text('kode')->nullable(); // kode pemilih (encrypted) untuk kartu; dihapus setelah ditutup
            $table->char('kode_hash', 64)->nullable()->unique();
            $table->boolean('sudah_memilih')->default(false);

            $table->unique(['evoting_id', 'santri_id']);
            $table->unique(['evoting_id', 'user_id']);
        });

        // Kotak suara: tanpa kolom identitas & tanpa stempel waktu (anti-korelasi).
        // ID acak (UUID v4), bukan auto-increment: urutan suara tidak bisa dicocokkan dengan urutan log audit (D-098).
        Schema::create('evoting_suara', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('evoting_id')->constrained('evoting')->cascadeOnDelete();
            $table->foreignId('evoting_kandidat_id')->constrained('evoting_kandidat')->cascadeOnDelete();
            $table->char('pemilih_hash', 64);

            $table->unique(['evoting_id', 'pemilih_hash']);
        });

        Schema::create('buku_tamu', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('nama', 150);
            $table->string('instansi', 150)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('keperluan', 255);
            $table->string('bertemu', 150)->nullable();
            $table->unsignedSmallInteger('jumlah_orang')->default(1);
            $table->timestamp('masuk_pada');
            $table->timestamp('keluar_pada')->nullable();
            $table->string('sumber', 10)->default('petugas'); // petugas|kiosk
            $pembuat($table);
            $table->softDeletes();

            $table->index('masuk_pada');
        });
    }

    public function down(): void
    {
        foreach (['buku_tamu', 'evoting_suara', 'evoting_pemilih', 'evoting_kandidat', 'evoting', 'survei_jawaban', 'survei_respon',
            'survei_pertanyaan', 'survei', 'rapat_tindak_lanjut', 'rapat_peserta', 'rapat', 'surat_keluar', 'surat_template', 'disposisi',
            'surat_masuk', 'tiket_balasan', 'tiket', 'kb_artikel', 'pesan_laporan', 'pesan', 'pesan_anggota', 'pesan_thread', 'pengumuman'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

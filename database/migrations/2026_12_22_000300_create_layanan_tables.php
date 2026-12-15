<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * SPEC §6.12–§6.14 (Fase 8): perpustakaan, sarpras (ruang ber-QR, inventaris, laporan kerusakan, peminjaman,
     * pemeliharaan), bel digital (profil, jadwal, suara, log), alumni + info + tracer study bertoken.
     */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        // ── Perpustakaan ──────────────────────────────────────────────
        Schema::create('perpustakaan_kategori', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('kode', 20)->unique(); // mis. DDC 297
            $table->string('nama', 100);
            $pembuat($table);
        });

        Schema::create('perpustakaan_buku', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('perpustakaan_kategori_id')->nullable()->constrained('perpustakaan_kategori')->nullOnDelete();
            $table->string('judul', 255);
            $table->string('pengarang', 191)->nullable();
            $table->string('penerbit', 150)->nullable();
            $table->unsignedSmallInteger('tahun_terbit')->nullable();
            $table->string('isbn', 20)->nullable();
            $table->string('bahasa', 10)->default('id'); // id|ar|en
            $table->text('sinopsis')->nullable();
            $table->string('berkas_digital', 255)->nullable(); // PDF di disk privat
            $pembuat($table);
            $table->softDeletes();

            $table->index('judul');
        });

        Schema::create('perpustakaan_eksemplar', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('perpustakaan_buku_id')->constrained('perpustakaan_buku');
            $table->string('barcode', 30)->unique();
            $table->string('lokasi_rak', 30)->nullable();
            $table->string('kondisi', 12)->default('baik'); // baik|rusak_ringan|rusak_berat|hilang
            $table->string('status', 12)->default('tersedia'); // tersedia|dipinjam|tidak_tersedia
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('perpustakaan_pinjam', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('perpustakaan_eksemplar_id')->constrained('perpustakaan_eksemplar');
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->foreignId('user_id')->nullable()->constrained(); // peminjam pegawai
            $table->date('tanggal_pinjam');
            $table->date('jatuh_tempo');
            $table->date('tanggal_kembali')->nullable();
            $table->unsignedSmallInteger('hari_terlambat')->default(0);
            $table->unsignedBigInteger('denda')->default(0); // rupiah
            $table->string('status_denda', 12)->default('nihil'); // nihil|belum|lunas|dibebaskan
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal')->nullOnDelete(); // D Kas / K Pendapatan lain-lain
            $table->string('catatan', 255)->nullable();
            $pembuat($table);

            $table->index(['tanggal_kembali', 'jatuh_tempo']);
        });

        // ── Sarpras ───────────────────────────────────────────────────
        Schema::table('ruang', function (Blueprint $table) {
            $table->string('kode_lapor', 16)->nullable()->unique()->after('kode'); // isi QR /lapor/{kode}
            $table->string('jenis', 20)->nullable()->after('nama'); // kelas|asrama|kantor|masjid|lab|lainnya
            $table->string('gedung', 60)->nullable()->after('jenis');
            $table->string('lantai', 10)->nullable()->after('gedung');
            $table->foreignId('pj_user_id')->nullable()->after('kapasitas')->constrained('users')->nullOnDelete();
        });

        // Ruang yang sudah ada ikut mendapat kode QR lapor (acak, 10 karakter).
        foreach (DB::table('ruang')->whereNull('kode_lapor')->pluck('id') as $id) {
            DB::table('ruang')->where('id', $id)->update(['kode_lapor' => strtolower(Str::random(10))]);
        }

        Schema::create('inventaris', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('ruang_id')->nullable()->constrained('ruang')->nullOnDelete();
            $table->string('kode', 30)->unique();
            $table->string('nama', 150);
            $table->string('kategori', 40)->nullable();
            $table->string('merek', 80)->nullable();
            $table->unsignedInteger('jumlah')->default(1);
            $table->string('kondisi', 12)->default('baik'); // baik|rusak_ringan|rusak_berat|hilang
            $table->date('tanggal_perolehan')->nullable();
            $table->unsignedBigInteger('nilai_perolehan')->nullable();
            $table->foreignId('aset_tetap_id')->nullable()->constrained('aset_tetap')->nullOnDelete();
            $table->boolean('bisa_dipinjam')->default(false);
            $table->string('catatan', 255)->nullable();
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('laporan_kerusakan', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 20)->unique();
            $table->foreignId('ruang_id')->constrained('ruang');
            $table->foreignId('inventaris_id')->nullable()->constrained('inventaris')->nullOnDelete();
            $table->string('mode', 10)->default('biasa'); // biasa|rahasia|anonim
            $table->text('pelapor_nama')->nullable(); // encrypted; null bila anonim
            $table->text('pelapor_kontak')->nullable(); // encrypted; null bila anonim
            $table->foreignId('pelapor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('judul', 150);
            $table->text('uraian');
            $table->string('foto', 255)->nullable(); // disk privat
            $table->string('prioritas', 10)->default('sedang'); // rendah|sedang|tinggi|darurat
            $table->string('status', 12)->default('baru'); // baru|ditugaskan|dikerjakan|selesai|ditolak
            $table->foreignId('ditugaskan_ke')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ditugaskan_pada')->nullable();
            $table->date('target_selesai')->nullable();
            $table->text('catatan_penyelesaian')->nullable();
            $table->unsignedBigInteger('biaya')->nullable();
            $table->timestamp('selesai_pada')->nullable();
            $table->string('sumber', 10)->default('qr'); // qr|panel
            $pembuat($table);
            $table->softDeletes();

            $table->index(['status', 'prioritas']);
        });

        Schema::create('sarpras_peminjaman', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('peminjam_id')->constrained('users');
            $table->foreignId('ruang_id')->nullable()->constrained('ruang');
            $table->foreignId('inventaris_id')->nullable()->constrained('inventaris');
            $table->unsignedInteger('jumlah')->default(1);
            $table->dateTime('mulai');
            $table->dateTime('selesai');
            $table->string('keperluan', 255);
            $table->string('status', 12)->default('diajukan'); // diajukan|disetujui|ditolak|dipinjam|dikembalikan|dibatalkan
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->string('catatan', 255)->nullable();
            $table->timestamp('dikembalikan_pada')->nullable();
            $pembuat($table);

            $table->index(['ruang_id', 'mulai']);
        });

        Schema::create('pemeliharaan_jadwal', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('inventaris_id')->nullable()->constrained('inventaris')->nullOnDelete();
            $table->foreignId('ruang_id')->nullable()->constrained('ruang')->nullOnDelete();
            $table->string('nama', 150);
            $table->unsignedSmallInteger('interval_hari');
            $table->date('berikutnya');
            $table->foreignId('pj_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('aktif')->default(true);
            $pembuat($table);
        });

        Schema::create('pemeliharaan_log', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pemeliharaan_jadwal_id')->constrained('pemeliharaan_jadwal')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('hasil', 500);
            $table->unsignedBigInteger('biaya')->nullable();
            $pembuat($table);
        });

        // ── Bel digital ───────────────────────────────────────────────
        Schema::create('bel_profil', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('nama', 100);
            $table->string('jenis', 10); // reguler|ramadhan|ujian
            $table->boolean('aktif')->default(false); // hanya satu profil aktif per unit
            $table->date('berlaku_mulai')->nullable();
            $table->date('berlaku_selesai')->nullable();
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('bel_suara', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nama', 100);
            $table->string('jenis', 6); // audio|tts
            $table->string('berkas', 255)->nullable(); // audio di disk publik (mp3/ogg)
            $table->string('teks_tts', 500)->nullable();
            $table->unsignedSmallInteger('durasi_detik')->nullable();
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('bel_jadwal', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('bel_profil_id')->constrained('bel_profil')->cascadeOnDelete();
            $table->unsignedTinyInteger('hari'); // 1=Senin … 7=Ahad (ISO-8601)
            $table->time('jam');
            $table->string('label', 100);
            $table->foreignId('bel_suara_id')->nullable()->constrained('bel_suara')->nullOnDelete();
            $table->string('teks_tts', 500)->nullable(); // menimpa suara bila diisi
            $table->boolean('aktif')->default(true);
            $pembuat($table);

            $table->unique(['bel_profil_id', 'hari', 'jam']);
        });

        Schema::create('bel_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('bel_jadwal_id')->nullable()->constrained('bel_jadwal')->nullOnDelete();
            $table->date('tanggal');
            $table->timestamp('dibunyikan_pada');
            $table->string('label', 100);
            $table->string('jenis', 10); // jadwal|manual
            $table->string('audio_url', 255)->nullable();
            $table->string('teks_tts', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['bel_jadwal_id', 'tanggal']);
            $table->index('dibunyikan_pada');
        });

        // ── Alumni ────────────────────────────────────────────────────
        Schema::create('alumni', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->nullable()->unique()->constrained('santri')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('nama', 150);
            $table->unsignedSmallInteger('angkatan'); // tahun lulus
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('kota', 100)->nullable();
            $table->string('kegiatan', 12)->nullable(); // kuliah|bekerja|wirausaha|mengabdi|lainnya
            $table->string('instansi', 191)->nullable();
            $table->boolean('tampil_direktori')->default(false); // opt-in
            $table->char('tracer_token_hash', 64)->nullable()->unique();
            $table->timestamp('tracer_token_kedaluwarsa')->nullable();
            $table->timestamp('tracer_dikirim_pada')->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->index('angkatan');
        });

        Schema::create('alumni_info', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('jenis', 12); // lowongan|beasiswa|kegiatan
            $table->string('judul', 191);
            $table->text('isi');
            $table->string('tautan', 255)->nullable();
            $table->date('batas_waktu')->nullable();
            $table->boolean('terbit')->default(true);
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('tracer_respon', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alumni_id')->constrained('alumni');
            $table->unsignedSmallInteger('periode'); // tahun survei
            $table->string('kegiatan', 12);
            $table->string('instansi', 191)->nullable();
            $table->string('kota', 100)->nullable();
            $table->unsignedTinyInteger('relevansi')->nullable(); // 1–5: relevansi pendidikan pondok
            $table->unsignedTinyInteger('kepuasan')->nullable(); // 1–5
            $table->string('rentang_penghasilan', 20)->nullable();
            $table->text('saran')->nullable();
            $table->timestamps();

            $table->unique(['alumni_id', 'periode']);
        });
    }

    public function down(): void
    {
        foreach (['tracer_respon', 'alumni_info', 'alumni', 'bel_log', 'bel_jadwal', 'bel_suara', 'bel_profil', 'pemeliharaan_log',
            'pemeliharaan_jadwal', 'sarpras_peminjaman', 'laporan_kerusakan', 'inventaris'] as $tabel) {
            Schema::dropIfExists($tabel);
        }

        Schema::table('ruang', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pj_user_id');
            $table->dropUnique(['kode_lapor']);
            $table->dropColumn(['kode_lapor', 'jenis', 'gedung', 'lantai']);
        });

        foreach (['perpustakaan_pinjam', 'perpustakaan_eksemplar', 'perpustakaan_buku', 'perpustakaan_kategori'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

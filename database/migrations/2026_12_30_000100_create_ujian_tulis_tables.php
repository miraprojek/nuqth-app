<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12C-2 (D-149…D-152): perencanaan & pelaksanaan ujian tulis di atas `ujian_event`. Aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::table('mapel', function (Blueprint $table) {
            $table->string('kesukaran', 10)->nullable()->after('kkm'); // ringan|sedang|berat; kosong = sedang
            $table->boolean('non_tulis')->default(false)->after('kesukaran'); // tidak pernah diujikan tulis
        });

        Schema::table('ujian_event', function (Blueprint $table) {
            $table->foreignId('disalin_dari_id')->nullable()->after('pengaturan')->constrained('ujian_event')->nullOnDelete();
            $table->char('layar_token', 40)->nullable()->unique()->after('disalin_dari_id'); // layar tunggu lisan publik
        });

        Schema::table('ujian_ruang_event', function (Blueprint $table) {
            $table->boolean('jk_otomatis')->default(false)->after('jk_khusus'); // L/P hasil Smart Seating, boleh dihitung ulang
        });

        Schema::create('ujian_agenda', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->string('judul', 150);
            $table->date('mulai');
            $table->date('selesai');
            $table->foreignId('pic_pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->unsignedTinyInteger('progres')->default(0); // 0–100
            $table->unsignedSmallInteger('urutan')->default(0);
            $pembuat($table);
        });

        Schema::create('ujian_kepanitiaan', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->string('jabatan', 80);
            $table->string('seksi', 80)->nullable();
            $table->string('uraian', 300)->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);
            $pembuat($table);
            $table->unique(['ujian_event_id', 'pegawai_id', 'jabatan']);
        });

        Schema::create('ujian_tulis_jadwal', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->foreignId('mapel_id')->constrained('mapel');
            $table->unsignedTinyInteger('tingkat');
            $table->date('tanggal');
            $table->unsignedTinyInteger('sesi_ke');
            $table->dateTime('mulai');
            $table->dateTime('selesai');
            $table->boolean('dikunci')->default(false); // tidak digeser penyusun otomatis
            $table->foreignId('korektor_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->date('tenggat_koreksi')->nullable();
            $table->unsignedSmallInteger('jumlah_dikoreksi')->default(0);
            $table->dateTime('nilai_dikunci_pada')->nullable();
            $table->foreignId('nilai_dikunci_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->json('analisis_json')->nullable();
            $table->dateTime('analisis_pada')->nullable();
            $pembuat($table);
            $table->softDeletes();
            $table->index(['ujian_event_id', 'tanggal', 'sesi_ke']);
            $table->index(['mulai', 'selesai']);
        });

        // `mapel_kelas_id` = penjaga rombel murni: mapel hanya diuji di rombel yang memang memuatnya.
        Schema::create('ujian_tulis_jadwal_kelas', function (Blueprint $table) {
            $table->foreignId('ujian_tulis_jadwal_id')->constrained('ujian_tulis_jadwal')->cascadeOnDelete();
            $table->foreignId('kelas_id')->constrained('kelas');
            $table->foreignId('mapel_kelas_id')->constrained('mapel_kelas');
            $table->primary(['ujian_tulis_jadwal_id', 'kelas_id'], 'utjk_primary');
            $table->index('mapel_kelas_id');
        });

        Schema::create('ujian_naskah', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_tulis_jadwal_id')->unique()->constrained('ujian_tulis_jadwal')->cascadeOnDelete();
            $table->foreignId('pembuat_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->foreignId('penelaah_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->date('tenggat')->nullable();
            $table->string('status', 12)->default('belum'); // belum|dikirim|review|revisi|disetujui|digandakan
            $table->unsignedSmallInteger('halaman')->nullable();
            $table->json('berkas')->nullable(); // [{path, nama, ukuran, sha256, pada, oleh}] versi terakhir di ujung; disk privat
            $table->json('riwayat')->nullable(); // [{status, catatan, pada, oleh}]
            $table->text('kunci_pg')->nullable(); // terenkripsi: {nomor: kunci}
            $table->unsignedSmallInteger('jumlah_cetak')->nullable();
            $table->dateTime('pengingat_pada')->nullable();
            $pembuat($table);
        });

        Schema::create('ujian_ruang_sesi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->date('tanggal');
            $table->unsignedTinyInteger('sesi_ke');
            $table->foreignId('ruang_id')->constrained('ruang');
            $table->dateTime('mulai');
            $table->dateTime('selesai');
            $table->json('berita_acara')->nullable();
            $table->string('ttd_path')->nullable(); // PNG tanda tangan pengawas, disk privat
            $table->dateTime('ba_final_pada')->nullable();
            $table->foreignId('ba_final_oleh')->nullable()->constrained('users')->nullOnDelete();
            $pembuat($table);
            $table->unique(['ujian_event_id', 'tanggal', 'sesi_ke', 'ruang_id'], 'urs_unik');
            $table->index(['ruang_id', 'mulai']);
        });

        Schema::create('ujian_sesi_pengawas', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_event_id')->constrained('ujian_event')->cascadeOnDelete();
            $table->date('tanggal');
            $table->unsignedTinyInteger('sesi_ke');
            $table->foreignId('ujian_ruang_sesi_id')->nullable()->constrained('ujian_ruang_sesi')->cascadeOnDelete(); // null = cadangan
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->string('status', 10)->default('bertugas'); // bertugas|diganti
            $table->boolean('dikunci')->default(false);
            $table->dateTime('hadir_pada')->nullable();
            $table->foreignId('menggantikan_id')->nullable()->constrained('ujian_sesi_pengawas')->nullOnDelete();
            $table->string('alasan', 200)->nullable();
            $pembuat($table);
            $table->unique(['ujian_event_id', 'tanggal', 'sesi_ke', 'pegawai_id'], 'usp_unik');
        });

        Schema::create('ujian_tulis_hasil', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_tulis_jadwal_id')->constrained('ujian_tulis_jadwal')->cascadeOnDelete();
            $table->foreignId('ujian_event_peserta_id')->constrained('ujian_event_peserta')->cascadeOnDelete();
            $table->string('kehadiran', 10)->nullable(); // hadir|terlambat|izin|sakit|alpa
            $table->dateTime('hadir_pada')->nullable();
            $table->string('cara_hadir', 8)->nullable(); // qr|manual
            $table->uuid('klien_uuid')->nullable()->unique(); // kunci idempotensi antrean offline
            $table->json('jawaban_json')->nullable(); // {nomor: pilihan} untuk analisis butir
            $table->decimal('nilai', 5, 2)->nullable();
            $table->string('catatan', 200)->nullable();
            $table->dateTime('dikirim_ke_nilai_pada')->nullable();
            $table->string('susulan_status', 12)->nullable(); // dijadwalkan|selesai|batal
            $table->dateTime('susulan_mulai')->nullable();
            $table->dateTime('susulan_selesai')->nullable();
            $table->foreignId('susulan_ruang_id')->nullable()->constrained('ruang')->nullOnDelete();
            $table->foreignId('susulan_pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $pembuat($table);
            $table->unique(['ujian_tulis_jadwal_id', 'ujian_event_peserta_id'], 'uth_unik');
        });

        Schema::create('ujian_amplop', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('ujian_tulis_jadwal_id')->constrained('ujian_tulis_jadwal')->cascadeOnDelete();
            $table->foreignId('ujian_ruang_sesi_id')->constrained('ujian_ruang_sesi')->cascadeOnDelete();
            $table->char('kode', 16)->unique(); // isi QR label amplop
            $table->unsignedSmallInteger('jumlah_naskah');
            $table->unsignedSmallInteger('jumlah_ljk');
            $table->string('posisi', 12)->default('disegel'); // kejadian terakhir
            $pembuat($table);
            $table->unique(['ujian_tulis_jadwal_id', 'ujian_ruang_sesi_id'], 'ua_unik');
        });

        // Rantai penjagaan amplop: hanya tambah, tidak pernah diubah atau dihapus lewat aplikasi.
        Schema::create('ujian_amplop_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_amplop_id')->constrained('ujian_amplop')->cascadeOnDelete();
            $table->string('kejadian', 12); // disegel|diambil|dibuka|dikembalikan|diterima
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->unsignedSmallInteger('jumlah_ljk')->nullable();
            $table->smallInteger('selisih')->nullable(); // LJK kembali − peserta hadir
            $table->string('catatan', 200)->nullable();
            $table->uuid('klien_uuid')->nullable()->unique();
            $table->dateTime('pada');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['ujian_amplop_log', 'ujian_amplop', 'ujian_tulis_hasil', 'ujian_sesi_pengawas', 'ujian_ruang_sesi', 'ujian_naskah',
            'ujian_tulis_jadwal_kelas', 'ujian_tulis_jadwal', 'ujian_kepanitiaan', 'ujian_agenda'] as $tabel) {
            Schema::dropIfExists($tabel);
        }

        Schema::table('ujian_ruang_event', fn (Blueprint $table) => $table->dropColumn('jk_otomatis'));
        Schema::table('ujian_event', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disalin_dari_id');
            $table->dropColumn('layar_token');
        });
        Schema::table('mapel', fn (Blueprint $table) => $table->dropColumn(['kesukaran', 'non_tulis']));
    }
};

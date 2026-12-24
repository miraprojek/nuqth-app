<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12G-2 (D-224…D-230): profil kop dan nomor per penerbit, surat resmi (SK, SPA, tugas, keterangan), disposisi berjenjang. Aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('surat_profil', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('kunci', 20)->unique(); // "pondok" atau "unit-N"
            $table->foreignId('unit_id')->nullable()->constrained(); // null = pondok
            $table->string('kode_surat_lembaga', 20)->unique();
            $table->string('yayasan', 150)->nullable();
            $table->string('lembaga', 150);
            $table->string('subjudul', 150)->nullable();
            $table->string('identitas_izin', 200)->nullable(); // NSP/piagam atau NPSN/akreditasi
            $table->string('alamat', 300)->nullable();
            $table->string('telepon', 30)->nullable();
            $table->string('surel', 150)->nullable();
            $table->string('laman', 150)->nullable();
            $table->string('kota', 100)->nullable();
            $table->string('logo', 255)->nullable(); // disk privat, nama = SHA-256, tidak pernah ditimpa
            $table->boolean('pakai_logo_yayasan')->default(false);
            $table->foreignId('penandatangan_pegawai_id')->nullable()->constrained('pegawai');
            $table->string('penandatangan_nama', 150)->nullable();
            $table->string('penandatangan_jabatan', 150)->nullable();
            $table->string('penandatangan_nomor', 50)->nullable();
            $table->string('pola_nomor', 80);
            $table->json('kode_jenis');
            $pembuat($table);
        });

        Schema::create('surat_counter', function (Blueprint $table) {
            $table->id();
            $table->string('kunci_penerbit', 20);
            $table->string('jenis', 20);
            $table->unsignedSmallInteger('tahun');
            $table->unsignedInteger('terakhir')->default(0);
            $table->unique(['kunci_penerbit', 'jenis', 'tahun']);
        });

        Schema::table('dokumen_verifikasi', fn (Blueprint $table) => $table->unsignedBigInteger('unit_id')->nullable()->change());

        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->string('nomor', 100)->nullable()->change();
            $table->string('jenis_surat', 20)->default('umum')->after('id');
            $table->string('kunci_penerbit', 20)->default('umum')->after('jenis_surat'); // umum|pondok|unit-N
            $table->foreignId('masa_khidmat_id')->nullable()->constrained('masa_khidmat');
            $table->foreignId('induk_id')->nullable()->constrained('surat_keluar'); // SK dasar bagi SPA dan SK susulan
            $table->foreignId('menggantikan_id')->nullable()->constrained('surat_keluar');
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai');
            $table->foreignId('penandatangan_pegawai_id')->nullable()->constrained('pegawai');
            $table->string('penandatangan_nomor', 50)->nullable();
            $table->json('isi_json')->nullable();
            $table->tinyInteger('koreksi_hijriah')->nullable(); // null = pengaturan surat.koreksi_hijriah
            $table->string('catatan', 255)->nullable(); // alasan dikembalikan
            $table->string('alasan_ganti', 255)->nullable();
            $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diajukan_pada')->nullable();
            $table->char('sidik_ajuan', 64)->nullable();
            $table->json('data')->nullable(); // isi, kop, dan logo beku saat disahkan
            $table->foreignId('dokumen_verifikasi_id')->nullable()->constrained('dokumen_verifikasi');
            $table->string('kunci_spa', 50)->nullable()->unique(); // induk-pegawai selama draf sampai sah
            $table->dropUnique('surat_keluar_urut_unik');
            $table->unique(['kunci_penerbit', 'kode', 'tahun', 'urut'], 'surat_keluar_penerbit_urut_unik');
            $table->index(['jenis_surat', 'unit_id', 'status']);
        });

        Schema::table('surat_masuk', fn (Blueprint $table) => $table->string('klasifikasi', 100)->nullable()->after('sifat'));

        Schema::table('disposisi', function (Blueprint $table) {
            $table->foreignId('induk_id')->nullable()->after('surat_masuk_id')->constrained('disposisi');
            $table->foreignId('divisi_id')->nullable()->after('kepada_user_id')->constrained('divisi');
        });

        Schema::table('pegawai', fn (Blueprint $table) => $table->string('asal_daerah', 100)->nullable()->after('alamat'));

        Schema::create('surat_cetak', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->json('surat_ids');
            $table->string('status', 10)->default('antre'); // antre|proses|selesai|gagal
            $table->unsignedSmallInteger('jumlah')->default(0);
            $table->unsignedInteger('durasi_ms')->nullable();
            $table->string('path')->nullable();
            $table->text('galat')->nullable();
            $table->dateTime('mulai_pada')->nullable();
            $table->dateTime('selesai_pada')->nullable();
            $pembuat($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surat_cetak');
        Schema::table('pegawai', fn (Blueprint $table) => $table->dropColumn('asal_daerah'));
        Schema::table('disposisi', function (Blueprint $table) {
            $table->dropConstrainedForeignId('divisi_id');
            $table->dropConstrainedForeignId('induk_id');
        });
        Schema::table('surat_masuk', fn (Blueprint $table) => $table->dropColumn('klasifikasi'));
        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->dropUnique('surat_keluar_penerbit_urut_unik');
            $table->unique(['kode', 'tahun', 'urut'], 'surat_keluar_urut_unik');

            foreach (['masa_khidmat_id', 'induk_id', 'menggantikan_id', 'pegawai_id', 'penandatangan_pegawai_id', 'diajukan_oleh', 'dokumen_verifikasi_id'] as $kolom) {
                $table->dropConstrainedForeignId($kolom);
            }

            $table->dropIndex(['jenis_surat', 'unit_id', 'status']);
            $table->dropUnique(['kunci_spa']);
            $table->dropColumn(['jenis_surat', 'kunci_penerbit', 'penandatangan_nomor', 'isi_json', 'koreksi_hijriah', 'catatan', 'alasan_ganti', 'diajukan_pada', 'sidik_ajuan', 'data', 'kunci_spa']);
        });
        Schema::dropIfExists('surat_counter');
        Schema::dropIfExists('surat_profil');
    }
};

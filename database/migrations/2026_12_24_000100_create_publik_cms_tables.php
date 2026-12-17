<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §6.16 Website Publik (CMS) & §11 halaman publik (Fase 10): Galeri Pondok yang menyuplai foto beranda
     * publik (hero, kartu unggulan, detail), berita, dan permintaan hapus data (privasi).
     */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        $varian = function (Blueprint $table): void {
            // Disk `public`. Varian WebP ber-hash dibuat job OlahVarianGaleri (D-117); null = belum diolah.
            $table->string('foto_asli', 255)->nullable();
            $table->string('foto_besar', 255)->nullable();   // ≤ 2400 px lebar (hero)
            $table->string('foto_detail', 255)->nullable();  // ≤ 1600 px lebar (layar detail)
            $table->string('foto_kartu', 255)->nullable();   // 406 × 536 (203:268)
            $table->string('foto_kartu2x', 255)->nullable(); // 812 × 1072
            $table->string('foto_mini', 255)->nullable();    // 240 × 240 (thumbnail bulat)
            $table->string('warna_dominan', 7)->nullable();  // #RRGGBB untuk placeholder
            $table->unsignedSmallInteger('lebar')->nullable();
            $table->unsignedSmallInteger('tinggi')->nullable();
        };

        Schema::create('galeri_pondok', function (Blueprint $table) use ($pembuat, $varian) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('judul', 150);
            $table->string('judul_singkat', 40);
            $table->string('subjudul_singkat', 80)->nullable();
            $table->string('slug', 170)->unique();
            $table->string('kategori', 16); // asrama|tahfidz|akademik|fasilitas|kegiatan
            $table->string('slot_publik', 10)->default('umum'); // hero|unggulan|umum
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->text('deskripsi')->nullable();
            $table->json('keunggulan')->nullable(); // ≤ 6 × {ikon, judul, teks}
            $table->unsignedBigInteger('spmb_jalur_id')->nullable(); // FK ditambahkan migrasi SPMB
            $varian($table);
            $table->string('alt_teks', 200)->nullable();
            $table->boolean('is_tayang')->default(true);
            $table->timestamp('terbit_pada')->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['slot_publik', 'is_tayang', 'urutan']);
            $table->index('kategori');
        });

        Schema::create('galeri_foto', function (Blueprint $table) use ($pembuat, $varian) {
            $table->id();
            $table->foreignId('galeri_pondok_id')->constrained('galeri_pondok')->cascadeOnDelete();
            $varian($table);
            $table->string('keterangan', 200)->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);
            $pembuat($table);
            $table->softDeletes();

            $table->index(['galeri_pondok_id', 'urutan']);
        });

        Schema::create('berita', function (Blueprint $table) use ($pembuat, $varian) {
            $table->id();
            $table->string('judul', 191);
            $table->string('slug', 210)->unique();
            $table->string('ringkasan', 300)->nullable();
            $table->longText('isi');
            $varian($table);
            $table->string('status', 10)->default('draf'); // draf|terbit
            $table->timestamp('terbit_pada')->nullable();
            $table->foreignId('penulis_id')->nullable()->constrained('users')->nullOnDelete();
            $pembuat($table);
            $table->softDeletes();

            $table->index(['status', 'terbit_pada']);
        });

        Schema::create('permintaan_hapus_data', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 24)->unique();
            $table->string('nama', 120);
            $table->string('kontak', 120); // HP atau email; ditampilkan bermasker
            $table->string('hubungan', 20); // santri|wali|alumni|pegawai|lainnya
            $table->text('alasan');
            $table->string('status', 12)->default('baru'); // baru|diproses|selesai|ditolak
            $table->text('catatan')->nullable();
            $table->foreignId('ditangani_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ditangani_pada')->nullable();
            $pembuat($table);
            $table->softDeletes();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permintaan_hapus_data');
        Schema::dropIfExists('berita');
        Schema::dropIfExists('galeri_foto');
        Schema::dropIfExists('galeri_pondok');
    }
};

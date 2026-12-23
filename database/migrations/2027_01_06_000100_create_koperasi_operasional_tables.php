<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12F-1 (D-205…D-210): barcode, nilai stok, shift kasir, PO & penerimaan, stock opname, batas wali, PIN belanja. Aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::table('produk', function (Blueprint $table) {
            $table->string('barcode', 48)->nullable()->after('kode');
            $table->unsignedInteger('stok_minimum')->default(0)->after('stok');
            $table->unsignedBigInteger('nilai_stok')->default(0)->after('stok_minimum'); // sumber kebenaran nilai persediaan
            $table->unique(['outlet_id', 'barcode']);
        });
        DB::table('produk')->where('stok', '>', 0)->update(['nilai_stok' => DB::raw('stok * harga_pokok')]);

        Schema::create('koperasi_shift', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('outlet_id')->constrained('outlet');
            $table->foreignId('kasir_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('kunci_buka')->nullable()->unique(); // = outlet_id selama terbuka, lalu null
            $table->string('status', 15)->default('buka'); // buka|tutup|diverifikasi
            $table->dateTime('dibuka_at');
            $table->dateTime('ditutup_at')->nullable();
            $table->unsignedBigInteger('modal_awal')->default(0);
            $table->bigInteger('kas_sistem')->nullable();
            $table->unsignedBigInteger('kas_fisik')->nullable();
            $table->bigInteger('selisih')->nullable(); // fisik − sistem
            $table->json('pecahan')->nullable();
            $table->unsignedBigInteger('setoran')->nullable();
            $table->foreignId('akun_setoran_id')->nullable()->constrained('akun');
            $table->string('catatan_kasir', 255)->nullable();
            $table->string('catatan_verifikasi', 255)->nullable();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diverifikasi_at')->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->json('data')->nullable(); // isi laporan yang dibekukan saat verifikasi
            $pembuat($table);
            $table->softDeletes();
            $table->index(['outlet_id', 'status']);
        });

        Schema::table('penjualan', function (Blueprint $table) {
            $table->string('kunci', 64)->nullable()->unique()->after('nomor'); // idempoten: satu klik bayar = satu transaksi
            $table->foreignId('shift_id')->nullable()->after('kasir_id')->constrained('koperasi_shift');
            $table->foreignId('batal_shift_id')->nullable()->after('shift_id')->constrained('koperasi_shift'); // laci yang mengeluarkan uang pengembalian
        });

        Schema::create('koperasi_po', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('outlet_id')->constrained('outlet');
            $table->foreignId('vendor_id')->constrained('vendor');
            $table->date('tanggal');
            $table->date('perkiraan_datang')->nullable();
            $table->string('status', 15)->default('draf'); // draf|menunggu|dipesan|sebagian|diterima|ditutup|batal
            $table->unsignedBigInteger('total')->default(0);
            $table->string('catatan', 255)->nullable();
            $table->string('alasan', 255)->nullable(); // alasan ditolak/dibatalkan/ditutup
            $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dipesan_at')->nullable();
            $table->json('data')->nullable(); // isi PO yang dibekukan saat dipesan
            $pembuat($table);
            $table->softDeletes();
            $table->index(['outlet_id', 'status']);
        });

        Schema::create('koperasi_po_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('koperasi_po_id')->constrained('koperasi_po')->cascadeOnDelete();
            $table->foreignId('produk_id')->constrained('produk');
            $table->string('nama', 150);
            $table->unsignedInteger('qty_pesan');
            $table->unsignedInteger('qty_terima')->default(0);
            $table->unsignedBigInteger('harga');
            $table->unique(['koperasi_po_id', 'produk_id']);
        });

        Schema::create('koperasi_terima', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->string('kunci', 64)->nullable()->unique();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('koperasi_po_id')->constrained('koperasi_po');
            $table->date('tanggal');
            $table->string('no_faktur', 60)->nullable();
            $table->string('cara_bayar', 5); // kas|utang
            $table->unsignedBigInteger('total');
            $table->foreignId('utang_id')->nullable()->constrained('utang');
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->string('status', 10)->default('diterima'); // diterima|batal
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('koperasi_terima_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('koperasi_terima_id')->constrained('koperasi_terima')->cascadeOnDelete();
            $table->foreignId('koperasi_po_item_id')->constrained('koperasi_po_item');
            $table->foreignId('produk_id')->constrained('produk');
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('harga');
            $table->unsignedBigInteger('nilai');
        });

        Schema::create('koperasi_opname', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('outlet_id')->constrained('outlet');
            $table->unsignedBigInteger('kunci_aktif')->nullable()->unique(); // = outlet_id selama belum disahkan/dibatalkan
            $table->string('status', 15)->default('hitung'); // hitung|diajukan|disahkan|batal
            $table->date('tanggal');
            $table->string('catatan', 255)->nullable();
            $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disahkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('disahkan_at')->nullable();
            $table->bigInteger('nilai_selisih')->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->json('data')->nullable(); // berita acara yang dibekukan saat disahkan
            $pembuat($table);
            $table->softDeletes();
            $table->index(['outlet_id', 'status']);
        });

        Schema::create('koperasi_opname_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('koperasi_opname_id')->constrained('koperasi_opname')->cascadeOnDelete();
            $table->foreignId('produk_id')->constrained('produk');
            $table->unsignedInteger('stok_buku'); // stok saat dihitung
            $table->unsignedInteger('stok_fisik');
            $table->boolean('hitung_ulang')->default(false);
            $table->bigInteger('nilai')->nullable(); // nilai selisih saat disahkan
            $table->string('catatan', 255)->nullable();
            $table->foreignId('dihitung_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dihitung_at');
            $table->unique(['koperasi_opname_id', 'produk_id']);
        });

        Schema::table('batas_belanja', function (Blueprint $table) {
            $table->unsignedBigInteger('batas_harian')->nullable()->change(); // null = ikut bawaan pondok
            $table->unsignedBigInteger('batas_wali')->nullable()->after('batas_harian');
            $table->foreignId('batas_wali_oleh')->nullable()->after('batas_wali')->constrained('users')->nullOnDelete();
            $table->dateTime('batas_wali_at')->nullable()->after('batas_wali_oleh');
            $table->string('pin_hash')->nullable()->after('catatan');
            $table->unsignedTinyInteger('pin_gagal')->default(0)->after('pin_hash');
            $table->dateTime('pin_terkunci_hingga')->nullable()->after('pin_gagal');
            $table->dateTime('pin_diubah_at')->nullable()->after('pin_terkunci_hingga');
            $table->foreignId('pin_diubah_oleh')->nullable()->after('pin_diubah_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('batas_belanja', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batas_wali_oleh');
            $table->dropConstrainedForeignId('pin_diubah_oleh');
            $table->dropColumn(['batas_wali', 'batas_wali_at', 'pin_hash', 'pin_gagal', 'pin_terkunci_hingga', 'pin_diubah_at']);
        });

        foreach (['koperasi_opname_item', 'koperasi_opname', 'koperasi_terima_item', 'koperasi_terima', 'koperasi_po_item', 'koperasi_po'] as $tabel) {
            Schema::dropIfExists($tabel);
        }

        Schema::table('penjualan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shift_id');
            $table->dropConstrainedForeignId('batal_shift_id');
            $table->dropUnique(['kunci']);
            $table->dropColumn('kunci');
        });

        Schema::dropIfExists('koperasi_shift');

        Schema::table('produk', function (Blueprint $table) {
            $table->index('outlet_id'); // kunci asing butuh indeks sebelum unik gabungan dilepas
            $table->dropUnique(['outlet_id', 'barcode']);
            $table->dropColumn(['barcode', 'stok_minimum', 'nilai_stok']);
        });
    }
};

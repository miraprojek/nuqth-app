<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 7 — Keuangan lanjutan (SPEC §6.10, §6.11, §7.5, §7.6, §9): titipan lebih bayar, payment gateway,
 * gaji & honor, cuti, utang usaha, pinjaman pegawai, aset tetap & penyusutan, anggaran (RAPBS/RKAS) & Dana BOS,
 * pajak (PPh 21/23, bukti potong), tabungan santri, donasi/infak, koperasi multi-outlet & saldo santri.
 *
 * Uang = BIGINT rupiah tanpa desimal. Semua kejadian finansial dijurnal lewat JurnalPoster (D-072).
 */
return new class extends Migration
{
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        // ------------------------------------------------------------ titipan (lebih bayar) santri
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->unsignedBigInteger('titipan')->default(0)->after('jumlah_diterima'); // kelebihan bayar → Titipan Santri
            $table->foreignId('payment_invoice_id')->nullable()->after('ref_gateway');
        });

        Schema::create('titipan_mutasi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->date('tanggal');
            $table->string('jenis', 10); // masuk|pakai|kembali
            $table->bigInteger('jumlah'); // + masuk, − pakai/kembali
            $table->foreignId('pembayaran_id')->nullable()->constrained('pembayaran'); // asal (masuk) / pemakaian (pakai)
            $table->foreignId('akun_kas_id')->nullable()->constrained('akun'); // pengembalian tunai
            $table->string('keterangan', 255)->nullable();
            $table->string('status', 6)->default('aktif'); // aktif|batal
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);

            $table->index(['santri_id', 'status']);
        });

        // ------------------------------------------------------------ payment gateway
        Schema::create('payment_invoices', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 40)->unique(); // order_id / external_id ke gateway
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->string('gateway', 12); // midtrans|xendit
            $table->string('metode', 10); // va|qris|tautan
            $table->string('bank', 20)->nullable();
            $table->unsignedBigInteger('jumlah');
            $table->json('tagihan_ids')->nullable();
            $table->string('status', 12)->default('baru'); // baru|menunggu|dibayar|kedaluwarsa|gagal|batal
            $table->string('ref_gateway', 100)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('va_number', 40)->nullable();
            $table->text('qr_string')->nullable();
            $table->string('galat', 255)->nullable();
            $table->timestamp('kedaluwarsa_pada')->nullable();
            $table->timestamp('dibayar_pada')->nullable();
            $table->foreignId('pembayaran_id')->nullable()->constrained('pembayaran');
            $pembuat($table);

            $table->index(['santri_id', 'status']);
        });

        Schema::create('payment_gateway_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 12);
            $table->string('event_id', 150); // kunci idempotensi dari gateway
            $table->string('order_id', 60)->nullable();
            $table->string('status_gateway', 40)->nullable();
            $table->unsignedBigInteger('jumlah')->nullable();
            $table->json('payload');
            $table->boolean('signature_valid')->default(false);
            $table->string('hasil', 30)->nullable(); // diproses|diabaikan|ditolak_signature|galat
            $table->string('galat', 255)->nullable();
            $table->foreignId('payment_invoice_id')->nullable()->constrained('payment_invoices');
            $table->foreignId('pembayaran_id')->nullable()->constrained('pembayaran');
            $table->timestamp('diproses_pada')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'event_id']);
            $table->index('order_id');
        });

        // ------------------------------------------------------------ kepegawaian: gaji, honor, cuti (SPEC §7.5)
        Schema::create('gaji_komponen', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 100);
            $table->string('jenis', 10); // pendapatan|potongan
            $table->string('hitung', 10)->default('tetap'); // tetap|per_hadir|persen
            $table->foreignId('akun_id')->nullable()->constrained('akun'); // pendapatan: beban (null = bawaan per jenis pegawai); potongan: liabilitas/piutang
            $table->boolean('kena_pajak')->default(true);
            $table->boolean('is_aktif')->default(true);
            $table->unsignedSmallInteger('urutan')->default(0);
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('gaji_pegawai', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->foreignId('gaji_komponen_id')->constrained('gaji_komponen');
            $table->unsignedBigInteger('nominal')->default(0); // rupiah (tetap/per hadir) atau basis poin persen ×100 (persen)
            $pembuat($table);

            $table->unique(['pegawai_id', 'gaji_komponen_id']);
        });

        Schema::create('honor_tarif', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('pegawai_id')->nullable()->constrained('pegawai'); // tarif khusus pegawai
            $table->string('status_kepegawaian', 20)->nullable(); // tarif per status
            $table->unsignedBigInteger('tarif_per_jam');
            $table->date('berlaku_mulai');
            $table->string('keterangan', 255)->nullable();
            $pembuat($table);

            $table->index(['berlaku_mulai']);
        });

        Schema::create('gaji_periode', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->foreignId('unit_id')->nullable()->constrained(); // null = yayasan
            $table->string('status', 22)->default('draf'); // draf|menunggu_persetujuan|diposting|dibayar|ditolak|batal
            $table->unsignedInteger('jumlah_pegawai')->default(0);
            $table->unsignedBigInteger('total_bruto')->default(0);
            $table->unsignedBigInteger('total_potongan')->default(0);
            $table->unsignedBigInteger('total_neto')->default(0);
            $table->date('tanggal_posting')->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->date('tanggal_bayar')->nullable();
            $table->foreignId('akun_kas_id')->nullable()->constrained('akun');
            $table->foreignId('jurnal_bayar_id')->nullable()->constrained('jurnal');
            $pembuat($table);

            $table->string('kunci_aktif', 40)->nullable()
                ->storedAs("CASE WHEN status NOT IN ('batal','ditolak') THEN CONCAT(tahun, '|', bulan, '|', COALESCE(unit_id, 0)) ELSE NULL END");
            $table->unique('kunci_aktif');
        });

        Schema::create('gaji_slip', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('gaji_periode_id')->constrained('gaji_periode');
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->unsignedSmallInteger('jam_mengajar')->default(0);
            $table->unsignedSmallInteger('hari_hadir')->default(0);
            $table->unsignedBigInteger('tarif_per_jam')->default(0);
            $table->unsignedBigInteger('bruto')->default(0);
            $table->unsignedBigInteger('potongan')->default(0);
            $table->unsignedBigInteger('neto')->default(0);
            $pembuat($table);

            $table->unique(['gaji_periode_id', 'pegawai_id']);
        });

        Schema::create('gaji_slip_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gaji_slip_id')->constrained('gaji_slip')->cascadeOnDelete();
            $table->foreignId('gaji_komponen_id')->nullable()->constrained('gaji_komponen');
            $table->string('kode', 20);
            $table->string('nama', 120);
            $table->string('jenis', 10); // pendapatan|potongan
            $table->unsignedInteger('qty')->default(1);
            $table->unsignedBigInteger('tarif')->default(0);
            $table->unsignedBigInteger('jumlah');
            $table->foreignId('akun_id')->constrained('akun');
            $table->unsignedBigInteger('pinjaman_pegawai_id')->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);
        });

        Schema::create('cuti_jenis', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 100);
            $table->unsignedSmallInteger('kuota_tahunan')->default(0); // hari; 0 = tidak dibatasi saldo
            $table->boolean('potong_saldo')->default(true);
            $table->boolean('is_aktif')->default(true);
            $pembuat($table);
            $table->softDeletes();
        });

        Schema::create('cuti_pengajuan', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->foreignId('cuti_jenis_id')->constrained('cuti_jenis');
            $table->date('mulai');
            $table->date('selesai');
            $table->unsignedSmallInteger('hari');
            $table->string('alasan', 500);
            $table->string('status', 12)->default('diajukan'); // diajukan|disetujui|ditolak|dibatalkan
            $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->string('catatan_keputusan', 500)->nullable();
            $pembuat($table);

            $table->index(['pegawai_id', 'status']);
        });

        // ------------------------------------------------------------ utang usaha & pinjaman pegawai
        Schema::create('utang', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('vendor_id')->constrained('vendor');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->date('tanggal');
            $table->date('jatuh_tempo');
            $table->string('no_faktur', 60)->nullable();
            $table->string('keterangan', 255);
            $table->foreignId('akun_debit_id')->constrained('akun'); // beban/aset/persediaan
            $table->string('dana', 20)->default('tanpa_pembatasan');
            $table->unsignedBigInteger('jumlah');
            $table->unsignedBigInteger('terbayar')->default(0);
            $table->boolean('kena_pph23')->default(false);
            $table->string('status', 22)->default('belum'); // menunggu_persetujuan|belum|sebagian|lunas|ditolak|batal
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);

            $table->index(['status', 'jatuh_tempo']);
        });

        DB::statement('ALTER TABLE utang ADD CONSTRAINT utang_tidak_lebih_bayar CHECK (terbayar <= jumlah)');

        Schema::create('utang_pembayaran', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('utang_id')->constrained('utang');
            $table->date('tanggal');
            $table->unsignedBigInteger('jumlah'); // pengurang utang (bruto)
            $table->unsignedBigInteger('pph23')->default(0); // dipotong & disetor pondok
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->string('status', 6)->default('aktif'); // aktif|batal
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);
        });

        Schema::create('pinjaman_pegawai', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->date('tanggal');
            $table->unsignedBigInteger('jumlah');
            $table->unsignedTinyInteger('tenor_bulan');
            $table->unsignedBigInteger('cicilan');
            $table->unsignedBigInteger('terbayar')->default(0);
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->string('keterangan', 255)->nullable();
            $table->string('status', 22)->default('aktif'); // menunggu_persetujuan|aktif|lunas|ditolak|batal
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);

            $table->index(['pegawai_id', 'status']);
        });

        DB::statement('ALTER TABLE pinjaman_pegawai ADD CONSTRAINT pinjaman_tidak_lebih_bayar CHECK (terbayar <= jumlah)');

        Schema::create('pinjaman_angsuran', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pinjaman_pegawai_id')->constrained('pinjaman_pegawai');
            $table->date('tanggal');
            $table->unsignedBigInteger('jumlah');
            $table->string('sumber', 6); // gaji|tunai
            $table->foreignId('gaji_slip_id')->nullable()->constrained('gaji_slip');
            $table->foreignId('akun_kas_id')->nullable()->constrained('akun');
            $table->string('status', 6)->default('aktif');
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);
        });

        // ------------------------------------------------------------ aset tetap & penyusutan
        Schema::create('aset_tetap', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 150);
            $table->string('kategori', 12); // tanah|bangunan|kendaraan|peralatan
            $table->foreignId('akun_aset_id')->constrained('akun');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('lokasi', 120)->nullable();
            $table->date('tanggal_perolehan');
            $table->unsignedBigInteger('harga_perolehan');
            $table->unsignedBigInteger('nilai_residu')->default(0);
            $table->unsignedSmallInteger('umur_bulan')->default(0); // 0 = tidak disusutkan (tanah)
            $table->unsignedBigInteger('akumulasi_awal')->default(0); // penyusutan sebelum dicatat di aplikasi
            $table->unsignedBigInteger('akumulasi')->default(0); // total penyusutan tercatat (awal + bulanan)
            $table->string('dana', 20)->default('tanpa_pembatasan');
            $table->string('cara_perolehan', 10); // kas|utang|saldo_awal
            $table->foreignId('akun_kas_id')->nullable()->constrained('akun');
            $table->foreignId('vendor_id')->nullable()->constrained('vendor');
            $table->string('status', 22)->default('aktif'); // menunggu_persetujuan|aktif|dilepas|ditolak
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);
        });

        Schema::create('penyusutan', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('aset_tetap_id')->constrained('aset_tetap');
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->unsignedBigInteger('jumlah');
            $table->foreignId('jurnal_id')->constrained('jurnal');
            $pembuat($table);

            $table->unique(['aset_tetap_id', 'tahun', 'bulan']);
        });

        // ------------------------------------------------------------ anggaran (RAPBS/RKAS) & Dana BOS
        Schema::create('anggaran', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->unsignedSmallInteger('tahun');
            $table->string('jenis', 10); // rapbs|rkas_bos
            $table->string('nama', 150);
            $table->unsignedBigInteger('pagu_pendapatan')->default(0); // RKAS BOS: alokasi BOS diterima setahun
            $table->string('status', 10)->default('draf'); // draf|disahkan
            $table->foreignId('disahkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disahkan_pada')->nullable();
            $pembuat($table);

            $table->unique(['unit_id', 'tahun', 'jenis']);
        });

        Schema::create('anggaran_baris', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('anggaran_id')->constrained('anggaran')->cascadeOnDelete();
            $table->foreignId('akun_id')->constrained('akun');
            $table->string('uraian', 255);
            $table->string('komponen_bos', 30)->nullable(); // honor|sarpras|pembelajaran|...
            $table->unsignedBigInteger('jumlah');
            $pembuat($table);
        });

        Schema::create('bos_realisasi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('anggaran_baris_id')->constrained('anggaran_baris');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->date('tanggal');
            $table->string('uraian', 255);
            $table->string('komponen_bos', 30);
            $table->unsignedBigInteger('jumlah');
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->string('no_bukti', 60)->nullable();
            $table->string('status', 6)->default('aktif');
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);
        });

        // ------------------------------------------------------------ pajak (PPh 21/23)
        Schema::create('bukti_potong', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->string('jenis', 6); // pph21|pph23
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->string('penerima_type', 10); // pegawai|vendor
            $table->unsignedBigInteger('penerima_id');
            $table->string('nama_penerima', 150);
            $table->string('npwp', 30)->nullable();
            $table->unsignedBigInteger('bruto');
            $table->unsignedSmallInteger('tarif_bp'); // basis poin (500 = 5%)
            $table->unsignedBigInteger('pph');
            $table->string('sumber_type', 30);
            $table->unsignedBigInteger('sumber_id');
            $table->string('status', 10)->default('terutang'); // terutang|disetor|batal
            $table->foreignId('pajak_setor_id')->nullable();
            $pembuat($table);

            $table->index(['tahun', 'bulan', 'jenis', 'status']);
        });

        Schema::create('pajak_setor', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->string('jenis', 6);
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->date('tanggal');
            $table->unsignedBigInteger('jumlah');
            $table->string('ntpn', 40)->nullable();
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);
        });

        // ------------------------------------------------------------ tabungan santri & donasi
        Schema::create('tabungan_rekening', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('santri_id')->unique()->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->bigInteger('saldo')->default(0);
            $table->string('status', 6)->default('aktif'); // aktif|tutup
            $pembuat($table);
        });

        DB::statement('ALTER TABLE tabungan_rekening ADD CONSTRAINT tabungan_saldo_tidak_negatif CHECK (saldo >= 0)');

        Schema::create('tabungan_mutasi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('tabungan_rekening_id')->constrained('tabungan_rekening');
            $table->date('tanggal');
            $table->string('jenis', 6); // setor|tarik
            $table->unsignedBigInteger('jumlah');
            $table->bigInteger('saldo_setelah');
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->string('keterangan', 255)->nullable();
            $table->string('status', 6)->default('aktif');
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);
        });

        Schema::create('kampanye_donasi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 150);
            $table->text('deskripsi')->nullable();
            $table->unsignedBigInteger('target')->default(0);
            $table->string('dana', 20)->default('dengan_pembatasan');
            $table->date('mulai');
            $table->date('selesai')->nullable();
            $table->string('status', 8)->default('aktif'); // aktif|selesai
            $pembuat($table);
        });

        Schema::create('donasi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('kampanye_donasi_id')->nullable()->constrained('kampanye_donasi');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->date('tanggal');
            $table->string('nama_donatur', 150);
            $table->string('kontak', 60)->nullable();
            $table->boolean('anonim')->default(false);
            $table->unsignedBigInteger('jumlah');
            $table->string('dana', 20);
            $table->string('jenis', 10)->default('infak'); // infak|sedekah|wakaf|zakat|hibah
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->string('keterangan', 255)->nullable();
            $table->string('status', 8)->default('diterima'); // diterima|batal
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);
        });

        // ------------------------------------------------------------ koperasi & laundry (⚙ koperasi)
        Schema::create('outlet', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 120);
            $table->string('tipe', 6); // barang|jasa
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->boolean('is_aktif')->default(true);
            $pembuat($table);
        });

        Schema::create('produk', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('outlet_id')->constrained('outlet');
            $table->string('kode', 40);
            $table->string('nama', 150);
            $table->string('satuan', 20)->default('pcs');
            $table->unsignedBigInteger('harga_jual');
            $table->unsignedBigInteger('harga_pokok')->default(0); // rata-rata tertimbang (barang)
            $table->integer('stok')->default(0);
            $table->boolean('is_aktif')->default(true);
            $pembuat($table);

            $table->unique(['outlet_id', 'kode']);
        });

        DB::statement('ALTER TABLE produk ADD CONSTRAINT produk_stok_tidak_negatif CHECK (stok >= 0)');

        Schema::create('stok_mutasi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('produk_id')->constrained('produk');
            $table->date('tanggal');
            $table->string('jenis', 10); // pembelian|penjualan|opname|batal
            $table->integer('qty'); // + masuk, − keluar
            $table->unsignedBigInteger('harga_pokok');
            $table->bigInteger('nilai'); // qty × harga_pokok
            $table->string('referensi_type', 30)->nullable();
            $table->unsignedBigInteger('referensi_id')->nullable();
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);

            $table->index(['produk_id', 'tanggal']);
        });

        Schema::create('penjualan', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('outlet_id')->constrained('outlet');
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->date('tanggal');
            $table->string('metode', 6); // saldo|tunai
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('total_hpp')->default(0);
            $table->unsignedBigInteger('uang_diterima')->default(0);
            $table->string('status', 8)->default('selesai'); // selesai|batal
            $table->foreignId('kasir_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);

            $table->index(['santri_id', 'tanggal', 'status']);
            $table->index(['outlet_id', 'tanggal']);
        });

        Schema::create('penjualan_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penjualan_id')->constrained('penjualan');
            $table->foreignId('produk_id')->constrained('produk');
            $table->string('nama', 150);
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('harga');
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('hpp')->default(0);
        });

        Schema::create('saldo_santri_mutasi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->date('tanggal');
            $table->string('jenis', 10); // topup|belanja|batal
            $table->bigInteger('jumlah'); // + topup/batal, − belanja
            $table->bigInteger('saldo_setelah');
            $table->string('referensi_type', 30)->nullable();
            $table->unsignedBigInteger('referensi_id')->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);

            $table->index(['santri_id', 'id']);
        });

        Schema::create('topup_request', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('wali_id')->nullable()->constrained('wali');
            $table->unsignedBigInteger('jumlah');
            $table->string('metode', 10)->default('transfer'); // transfer|tunai
            $table->date('tanggal_transfer')->nullable();
            $table->string('bukti_path', 255)->nullable();
            $table->string('catatan', 255)->nullable();
            $table->string('status', 12)->default('menunggu'); // menunggu|diverifikasi|ditolak
            $table->foreignId('akun_kas_id')->nullable()->constrained('akun');
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diverifikasi_pada')->nullable();
            $table->string('alasan_tolak', 255)->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);

            $table->index(['status', 'created_at']);
        });

        Schema::create('batas_belanja', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('santri_id')->unique()->constrained('santri');
            $table->unsignedBigInteger('batas_harian');
            $table->string('catatan', 255)->nullable();
            $pembuat($table);
        });
    }

    public function down(): void
    {
        foreach (['batas_belanja', 'topup_request', 'saldo_santri_mutasi', 'penjualan_item', 'penjualan', 'stok_mutasi', 'produk', 'outlet',
            'donasi', 'kampanye_donasi', 'tabungan_mutasi', 'tabungan_rekening', 'pajak_setor', 'bukti_potong',
            'bos_realisasi', 'anggaran_baris', 'anggaran', 'penyusutan', 'aset_tetap', 'pinjaman_angsuran', 'pinjaman_pegawai',
            'utang_pembayaran', 'utang', 'cuti_pengajuan', 'cuti_jenis', 'gaji_slip_item', 'gaji_slip', 'gaji_periode', 'honor_tarif',
            'gaji_pegawai', 'gaji_komponen', 'payment_gateway_events', 'payment_invoices', 'titipan_mutasi'] as $tabel) {
            Schema::dropIfExists($tabel);
        }

        Schema::table('pembayaran', function (Blueprint $table) {
            $table->dropColumn(['titipan', 'payment_invoice_id']);
        });
    }
};

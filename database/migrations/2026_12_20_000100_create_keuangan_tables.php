<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 — Keuangan inti (SPEC §6.11, §7.6, §9): bagan akun ISAK 35, periode, jurnal double-entry,
 * vendor, tagihan & piutang santri (jenis, penerbitan massal, cicilan, potongan), pembayaran + alokasi,
 * bukti transfer, kas & bank, opname kas, rekonsiliasi bank, dan persetujuan generik (transaksi besar,
 * pembatalan/void, tutup buku).
 *
 * Uang = BIGINT rupiah tanpa desimal. Jurnal terposting tidak pernah diubah/dihapus: koreksi = jurnal pembalik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('akun', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 150);
            $table->string('tipe', 30); // aset|liabilitas|aset_neto_tanpa_pembatasan|aset_neto_dengan_pembatasan|pendapatan|beban
            $table->string('normal_balance', 6); // debit|kredit
            $table->foreignId('parent_id')->nullable()->constrained('akun')->nullOnDelete();
            $table->boolean('is_header')->default(false); // akun induk: tidak boleh diposting
            $table->boolean('is_kas_bank')->default(false);
            $table->string('jenis_kas', 6)->nullable(); // tunai|bank (untuk akun kas/bank)
            $table->string('kelompok_arus_kas', 10)->nullable(); // operasi|investasi|pendanaan
            $table->string('kode_sistem', 40)->nullable()->unique(); // dipakai posting rules, mis. piutang_santri
            $table->boolean('is_aktif')->default(true);
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tipe', 'is_aktif']);
        });

        Schema::create('periode_akuntansi', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->string('status', 10)->default('terbuka'); // terbuka|ditutup
            $table->timestamp('ditutup_pada')->nullable();
            $table->foreignId('ditutup_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tahun', 'bulan']);
        });

        Schema::create('jurnal', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->date('tanggal');
            $table->string('keterangan', 255);
            $table->string('sumber', 15); // tagihan|pembayaran|potongan|kas|manual|saldo_awal|opname|rekonsiliasi|pembatalan|penutupan
            $table->string('sumber_type', 40)->nullable(); // tabel subjek, mis. tagihan_batch, pembayaran
            $table->unsignedBigInteger('sumber_id')->nullable();
            $table->foreignId('unit_id')->nullable()->constrained(); // satu jurnal = satu unit (atau tingkat yayasan)
            $table->string('status', 6)->default('posted'); // posted|void
            $table->foreignId('void_of_id')->nullable()->constrained('jurnal'); // jurnal ini membalik jurnal tsb.
            $table->foreignId('dibalik_oleh_id')->nullable()->constrained('jurnal'); // jurnal pembaliknya
            $table->unsignedBigInteger('total'); // Σ debit = Σ kredit
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kanal', 10)->default('web');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tanggal', 'status']);
            $table->index(['sumber_type', 'sumber_id']);
        });

        Schema::create('jurnal_baris', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jurnal_id')->constrained('jurnal');
            $table->foreignId('akun_id')->constrained('akun');
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('kredit')->default(0);
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('dana', 20)->default('tanpa_pembatasan'); // tanpa_pembatasan|dengan_pembatasan
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('santri_id')->nullable()->constrained('santri');
            $table->unsignedSmallInteger('urutan')->default(0);

            $table->index(['akun_id', 'jurnal_id']);
            $table->index(['unit_id', 'dana']);
        });

        // Satu sisi per baris, tidak negatif, tidak nol (MySQL 8 CHECK).
        DB::statement('ALTER TABLE jurnal_baris ADD CONSTRAINT jurnal_baris_satu_sisi CHECK ((debit > 0 AND kredit = 0) OR (kredit > 0 AND debit = 0))');

        Schema::create('vendor', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 150);
            $table->string('kategori', 50)->nullable();
            $table->string('kontak', 100)->nullable();
            $table->string('telepon', 20)->nullable();
            $table->string('alamat', 255)->nullable();
            $table->string('npwp', 30)->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tagihan_jenis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = semua unit
            $table->string('kode', 20);
            $table->string('nama', 120);
            $table->string('kategori', 15); // spp|makan|asrama|daftar_ulang|kitab|seragam|kegiatan|lainnya
            $table->foreignId('akun_pendapatan_id')->constrained('akun');
            $table->string('dana', 20)->default('tanpa_pembatasan');
            $table->unsignedBigInteger('nominal_bawaan')->default(0);
            $table->string('periodik', 10)->default('bulanan'); // bulanan|sekali
            $table->unsignedTinyInteger('jatuh_tempo_hari')->default(10); // tanggal jatuh tempo pada bulan periode
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['unit_id', 'kode']);
        });

        Schema::create('tagihan_batch', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('tagihan_jenis_id')->constrained('tagihan_jenis');
            $table->string('periode', 20);
            $table->unsignedInteger('jumlah_tagihan');
            $table->unsignedBigInteger('total');
            $table->json('filter')->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tagihan', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('tagihan_jenis_id')->constrained('tagihan_jenis');
            $table->foreignId('tagihan_batch_id')->nullable()->constrained('tagihan_batch');
            $table->string('periode', 20); // YYYY-MM untuk bulanan, mis. TA 2026/2027 untuk sekali
            $table->string('keterangan', 200)->nullable();
            $table->string('dana', 20)->default('tanpa_pembatasan');
            $table->unsignedBigInteger('jumlah');
            $table->unsignedBigInteger('diskon')->default(0); // Σ potongan aktif (diskon/beasiswa/subsidi)
            $table->unsignedBigInteger('terbayar')->default(0); // Σ alokasi pembayaran diterima
            $table->date('tanggal');
            $table->date('jatuh_tempo');
            $table->string('status', 10)->default('belum'); // belum|sebagian|lunas|batal
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Satu tagihan aktif per santri × jenis × periode (penerbitan massal tidak ganda).
            $table->string('kunci_aktif', 80)->nullable()
                ->storedAs("CASE WHEN status <> 'batal' AND deleted_at IS NULL THEN CONCAT(santri_id, '|', tagihan_jenis_id, '|', periode) ELSE NULL END");
            $table->unique('kunci_aktif');
            $table->index(['santri_id', 'status']);
            $table->index(['unit_id', 'status', 'jatuh_tempo']);
        });

        DB::statement('ALTER TABLE tagihan ADD CONSTRAINT tagihan_tidak_lebih_bayar CHECK (diskon + terbayar <= jumlah)');

        Schema::create('tagihan_cicilan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tagihan_id')->constrained('tagihan');
            $table->unsignedTinyInteger('ke');
            $table->unsignedBigInteger('jumlah');
            $table->date('jatuh_tempo');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tagihan_id', 'ke']);
        });

        Schema::create('tagihan_potongan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tagihan_id')->constrained('tagihan');
            $table->foreignId('unit_id')->constrained();
            $table->string('jenis', 10); // diskon|beasiswa|subsidi
            $table->unsignedBigInteger('jumlah');
            $table->string('keterangan', 200);
            $table->string('status', 6)->default('aktif'); // aktif|batal
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('pembayaran', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique(); // nomor kwitansi
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal');
            $table->string('metode', 10); // tunai|transfer|gateway
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->unsignedBigInteger('jumlah'); // dialokasikan ke tagihan
            $table->unsignedTinyInteger('kode_unik')->default(0); // 2 digit transfer manual
            $table->unsignedBigInteger('jumlah_diterima'); // jumlah + kode unik
            $table->string('penyetor', 120)->nullable();
            $table->string('catatan', 255)->nullable();
            $table->string('ref_gateway', 100)->nullable();
            $table->string('status', 10)->default('diterima'); // diterima|batal
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->foreignId('diterima_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['santri_id', 'status']);
            $table->index(['tanggal', 'status']);
        });

        Schema::create('pembayaran_alokasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pembayaran_id')->constrained('pembayaran');
            $table->foreignId('tagihan_id')->constrained('tagihan');
            $table->unsignedBigInteger('jumlah');

            $table->unique(['pembayaran_id', 'tagihan_id']);
        });

        Schema::create('bukti_transfer', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal_transfer');
            $table->unsignedBigInteger('jumlah_transfer');
            $table->string('bank_pengirim', 60)->nullable();
            $table->string('nama_pengirim', 120)->nullable();
            $table->string('berkas_path', 255)->nullable(); // disk privat `local`
            $table->string('catatan', 255)->nullable();
            $table->string('sumber', 10)->default('petugas'); // petugas|wali
            $table->string('status', 12)->default('menunggu'); // menunggu|diverifikasi|ditolak
            $table->foreignId('pembayaran_id')->nullable()->constrained('pembayaran');
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diverifikasi_pada')->nullable();
            $table->string('alasan_tolak', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('kas_transaksi', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->date('tanggal');
            $table->string('jenis', 8); // masuk|keluar|mutasi (setor/tarik bank, pindah kas)
            $table->foreignId('akun_kas_id')->constrained('akun'); // kas/bank yang bertambah/berkurang (mutasi: sumber)
            $table->foreignId('akun_lawan_id')->constrained('akun'); // pendapatan/beban/dll (mutasi: kas/bank tujuan)
            $table->unsignedBigInteger('jumlah');
            $table->string('dana', 20)->default('tanpa_pembatasan');
            $table->string('keterangan', 255);
            $table->string('no_bukti', 60)->nullable();
            $table->foreignId('vendor_id')->nullable()->constrained('vendor');
            $table->string('status', 22)->default('posted'); // menunggu_persetujuan|posted|ditolak|batal
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tanggal', 'status']);
        });

        // Jurnal umum (manual) yang menunggu persetujuan transaksi besar disimpan sebagai draf: baris JSON.
        Schema::create('jurnal_draf', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->date('tanggal');
            $table->string('keterangan', 255);
            $table->json('baris');
            $table->unsignedBigInteger('total');
            $table->string('status', 22)->default('menunggu_persetujuan'); // menunggu_persetujuan|posted|ditolak
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('opname_kas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->date('tanggal');
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->bigInteger('saldo_buku');
            $table->unsignedBigInteger('saldo_fisik');
            $table->bigInteger('selisih'); // fisik − buku
            $table->json('rincian')->nullable(); // pecahan → lembar/keping
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal'); // penyesuaian selisih
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['akun_kas_id', 'tahun', 'bulan']);
        });

        Schema::create('rekonsiliasi_bank', function (Blueprint $table) {
            $table->id();
            $table->foreignId('akun_kas_id')->constrained('akun');
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->date('tanggal'); // tanggal saldo rekening koran (akhir bulan)
            $table->bigInteger('saldo_rekening_koran');
            $table->bigInteger('saldo_buku'); // sebelum penyesuaian
            $table->unsignedBigInteger('setoran_dalam_perjalanan')->default(0);
            $table->unsignedBigInteger('cek_beredar')->default(0);
            $table->unsignedBigInteger('biaya_bank')->default(0); // dibukukan lewat jurnal penyesuaian
            $table->unsignedBigInteger('pendapatan_bunga')->default(0);
            $table->bigInteger('selisih'); // tidak terjelaskan; 0 = cocok
            $table->string('catatan', 255)->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['akun_kas_id', 'tahun', 'bulan']);
        });

        Schema::create('persetujuan', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 20); // transaksi_besar|pembatalan|tutup_buku
            $table->string('subjek_type', 40);
            $table->unsignedBigInteger('subjek_id');
            $table->string('ringkasan', 255);
            $table->unsignedBigInteger('nominal')->default(0);
            $table->json('dampak')->nullable();
            $table->string('alasan', 500)->nullable(); // alasan pengajuan
            $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('diajukan_via', 10)->default('web');
            $table->unsignedBigInteger('agent_token_id')->nullable();
            $table->string('status', 12)->default('menunggu'); // menunggu|disetujui|ditolak
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->string('catatan_keputusan', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Satu pengajuan menunggu per subjek & jenis.
            $table->string('kunci_menunggu', 80)->nullable()
                ->storedAs("CASE WHEN status = 'menunggu' THEN CONCAT(jenis, '|', subjek_type, '|', subjek_id) ELSE NULL END");
            $table->unique('kunci_menunggu');
            $table->index(['status', 'jenis']);
        });
    }

    public function down(): void
    {
        foreach (['persetujuan', 'rekonsiliasi_bank', 'opname_kas', 'jurnal_draf', 'kas_transaksi', 'bukti_transfer', 'pembayaran_alokasi', 'pembayaran',
            'tagihan_potongan', 'tagihan_cicilan', 'tagihan', 'tagihan_batch', 'tagihan_jenis', 'vendor', 'jurnal_baris', 'jurnal', 'periode_akuntansi', 'akun'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

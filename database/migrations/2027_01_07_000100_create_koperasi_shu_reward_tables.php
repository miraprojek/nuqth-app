<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12F-2 (D-213…D-218): SHU koperasi, reward pegawai, saldo pegawai, dan PIN belanjanya. Aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('koperasi_shu', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('unit_id')->constrained();
            $table->unsignedSmallInteger('tahun');
            $table->string('kunci', 30)->nullable()->unique(); // "unit-tahun" selama berlaku, null setelah dibatalkan
            $table->string('status', 15)->default('diajukan'); // draf|diajukan|disahkan|batal
            $table->json('komponen'); // HasilUsaha: pendapatan, hpp, selisih, beban, hasil
            $table->unsignedBigInteger('total'); // SHU yang dialokasikan
            $table->json('alokasi'); // pos → {bp, nominal}
            $table->unsignedBigInteger('sisa_pembulatan')->default(0);
            $table->string('catatan', 255)->nullable();
            $table->foreignId('disusun_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disahkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('disahkan_at')->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $table->json('data')->nullable(); // isi dokumen yang dibekukan saat disahkan
            $pembuat($table);
            $table->softDeletes();
            $table->index(['unit_id', 'tahun']);
        });

        Schema::create('reward_pegawai', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('unit_id')->constrained();
            $table->string('sumber', 10); // kinerja|shu
            $table->foreignId('koperasi_shu_id')->nullable()->constrained('koperasi_shu');
            $table->date('tanggal');
            $table->string('alasan', 255);
            $table->unsignedBigInteger('total');
            $table->string('status', 15)->default('menunggu'); // menunggu|disetujui|ditolak|batal
            $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diputus_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diputus_at')->nullable();
            $table->string('catatan_putusan', 255)->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);
            $table->softDeletes();
            $table->index(['status', 'unit_id']);
        });

        Schema::create('reward_pegawai_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reward_pegawai_id')->constrained('reward_pegawai')->cascadeOnDelete();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->unsignedBigInteger('jumlah');
            $table->unique(['reward_pegawai_id', 'pegawai_id']);
        });

        Schema::create('saldo_pegawai_mutasi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->date('tanggal');
            $table->string('jenis', 10); // reward|belanja|batal
            $table->bigInteger('jumlah'); // + reward, − belanja, batal berlawanan dengan asalnya
            $table->unsignedBigInteger('saldo_setelah');
            $table->string('referensi_type', 30)->nullable();
            $table->unsignedBigInteger('referensi_id')->nullable();
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal');
            $pembuat($table);
            $table->index(['pegawai_id', 'id']);
            $table->index(['referensi_type', 'referensi_id']);
        });

        Schema::create('pegawai_belanja', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('pegawai_id')->unique()->constrained('pegawai');
            $table->string('pin_hash')->nullable();
            $table->unsignedTinyInteger('pin_gagal')->default(0);
            $table->dateTime('pin_terkunci_hingga')->nullable();
            $table->dateTime('pin_diubah_at')->nullable();
            $table->foreignId('pin_diubah_oleh')->nullable()->constrained('users')->nullOnDelete();
            $pembuat($table);
        });

        Schema::table('penjualan', function (Blueprint $table) {
            $table->string('metode', 15)->change(); // tunai|saldo|saldo_pegawai
            $table->foreignId('pegawai_id')->nullable()->after('santri_id')->constrained('pegawai');
        });
    }

    /** `metode` tetap 15 karakter: menyempitkannya memotong penjualan `saldo_pegawai`. */
    public function down(): void
    {
        Schema::table('penjualan', fn (Blueprint $table) => $table->dropConstrainedForeignId('pegawai_id'));

        foreach (['pegawai_belanja', 'saldo_pegawai_mutasi', 'reward_pegawai_item', 'reward_pegawai', 'koperasi_shu'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

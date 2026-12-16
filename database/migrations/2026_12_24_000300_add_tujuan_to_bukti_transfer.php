<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 10 M4 (D-118): konfirmasi transfer wali dari Portal dapat ditujukan ke tagihan (bawaan, kompatibel
 * dengan seluruh alur Fase 6/7) atau tabungan santri. Bukti bertujuan tabungan yang diverifikasi menjadi
 * setoran tabungan (tabungan_mutasi_id), bukan kwitansi pembayaran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bukti_transfer', function (Blueprint $table) {
            $table->string('tujuan', 10)->default('tagihan')->after('santri_id'); // tagihan|tabungan
            $table->foreignId('tabungan_mutasi_id')->nullable()->after('pembayaran_id')->constrained('tabungan_mutasi');
        });
    }

    public function down(): void
    {
        Schema::table('bukti_transfer', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tabungan_mutasi_id');
            $table->dropColumn('tujuan');
        });
    }
};

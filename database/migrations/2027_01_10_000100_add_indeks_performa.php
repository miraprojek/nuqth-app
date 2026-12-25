<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satu-satunya indeks yang terbukti mempercepat pada uji 3.000 santri (D-246, angka di docs/PERFORMA.md):
 * rekap absensi per tanggal di dasbor turun dari 167 ms ke 18 ms karena seluruh kolomnya terbaca dari indeks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absensi_harian', function (Blueprint $table): void {
            $table->index(['tanggal', 'status', 'deleted_at'], 'absensi_harian_tanggal_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('absensi_harian', function (Blueprint $table): void {
            $table->dropIndex('absensi_harian_tanggal_status_index');
        });
    }
};

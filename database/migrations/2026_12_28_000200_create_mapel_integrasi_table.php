<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12B (D-139): mapel tumpang tindih (nilai rujukan) & mapel 0 SKS yang terintegrasi ke mapel lain. */
    public function up(): void
    {
        Schema::create('mapel_integrasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mapel_id')->constrained('mapel')->cascadeOnDelete();
            $table->foreignId('mapel_induk_id')->constrained('mapel')->cascadeOnDelete();
            $table->string('mode', 14); // terintegrasi|nilai_rujukan
            $table->string('tahun_ajaran', 9); // nama periode, mis. 2026/2027 (berlaku lintas unit)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['mapel_id', 'mapel_induk_id', 'tahun_ajaran']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapel_integrasi');
    }
};

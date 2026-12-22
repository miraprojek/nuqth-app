<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tahap 12D-1 (D-164): satu mesin QR verifikasi untuk semua dokumen akademik (rapor, ASTS, KHS, analitik, profil; siap transkrip & ijazah).
     * Isi dokumen tidak disimpan — hanya sidik SHA-256 dan metadata publik yang lolos daftar putih (tanpa nilai/NIK/alamat/HP/tunggakan).
     */
    public function up(): void
    {
        Schema::create('dokumen_verifikasi', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 60)->unique();
            $table->string('jenis_dokumen', 30);
            $table->string('jalur', 20)->nullable(); // pondok_tmi|formal
            $table->foreignId('unit_id')->constrained('units');
            $table->string('subjek_type', 20); // santri|kelas|unit
            $table->unsignedBigInteger('subjek_id');
            $table->string('nomor_dokumen', 80)->nullable();
            $table->string('periode_label', 80);
            $table->char('payload_hash', 64);
            $table->char('tanda_tangan', 64); // HMAC app.key atas kode|payload_hash
            $table->boolean('final')->default(false);
            $table->string('status', 10)->default('sah'); // sah|diganti|dicabut
            $table->foreignId('diganti_oleh_id')->nullable()->constrained('dokumen_verifikasi')->nullOnDelete();
            $table->json('metadata_publik_json')->nullable();
            $table->foreignId('diterbitkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diterbitkan_at');
            $table->timestamp('dicabut_at')->nullable();
            $table->foreignId('dicabut_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('alasan_cabut', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['jenis_dokumen', 'subjek_type', 'subjek_id', 'periode_label', 'status'], 'dv_subjek_periode');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dokumen_verifikasi');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 12 (D-125…D-131):
 * - `agent_token`: token MCP khusus agent (awalan `nqa_`, hanya hash disimpan) dengan skop, risiko maks & kuota.
 * - `agent_aksi`: antrean persetujuan R2 (pratinjau dry-run, dampak, keputusan manusia).
 * - `agent_log_sesi`: jejak setiap panggilan tool (sumber hitungan kuota harian).
 * - `agent_idempotensi`: hasil panggilan tulis ber-`idempotency_key` (24 jam).
 * - `ai_pemakaian`: pemakaian AiGateway (token, biaya rupiah, status).
 * - `ai_tutor_sesi` / `ai_tutor_pesan`: riwayat AI Tutor santri (soft delete).
 * - `tur_progres`: status tur panduan interaktif per pengguna & skenario.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_token', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 120);
            $table->char('token_hash', 64)->unique();
            $table->string('awalan', 16);
            $table->foreignId('penanggung_jawab_id')->constrained('users');
            $table->json('skop');
            $table->json('unit_ids')->nullable();
            $table->string('risiko_maks', 2)->default('R1');
            $table->unsignedInteger('kuota_panggilan_harian')->default(500);
            $table->unsignedInteger('kuota_tulis_harian')->default(50);
            $table->json('ip_diizinkan')->nullable();
            $table->timestamp('kedaluwarsa_pada')->nullable();
            $table->timestamp('dicabut_pada')->nullable();
            $table->foreignId('dicabut_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('terakhir_dipakai_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('agent_aksi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_token_id')->constrained('agent_token');
            $table->string('tool', 80)->nullable();
            $table->string('action_key', 160);
            $table->string('action_class', 255);
            $table->string('judul', 200);
            $table->string('risiko', 2);
            $table->text('input');
            $table->text('ringkasan');
            $table->json('pratinjau')->nullable();
            $table->json('dampak')->nullable();
            $table->text('alasan')->nullable();
            $table->string('status', 16)->default('menunggu')->index();
            $table->timestamp('kedaluwarsa_pada')->index();
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->text('catatan')->nullable();
            $table->json('hasil')->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->timestamps();
            $table->index(['agent_token_id', 'status']);
        });

        Schema::create('agent_log_sesi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_token_id')->constrained('agent_token');
            $table->string('tool', 80);
            $table->string('risiko', 2);
            $table->boolean('menulis')->default(false);
            $table->string('status', 24);
            $table->json('input')->nullable();
            $table->unsignedInteger('durasi_ms')->default(0);
            $table->string('kode_galat', 60)->nullable();
            $table->foreignId('agent_aksi_id')->nullable()->constrained('agent_aksi')->nullOnDelete();
            $table->unsignedBigInteger('audit_log_id')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['agent_token_id', 'created_at']);
        });

        Schema::create('agent_idempotensi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_token_id')->constrained('agent_token')->cascadeOnDelete();
            $table->string('tool', 80);
            $table->string('kunci', 120);
            $table->char('hash_input', 64);
            $table->longText('hasil');
            $table->timestamp('kedaluwarsa_pada')->index();
            $table->timestamps();
            $table->unique(['agent_token_id', 'kunci'], 'agent_idem_token_kunci_unique');
        });

        Schema::create('ai_pemakaian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('agent_token_id')->nullable()->constrained('agent_token')->nullOnDelete();
            $table->string('fitur', 20);
            $table->string('penyedia', 20)->nullable();
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('token_masuk')->default(0);
            $table->unsignedInteger('token_keluar')->default(0);
            $table->unsignedInteger('biaya')->default(0);
            $table->string('status', 20);
            $table->unsignedInteger('durasi_ms')->default(0);
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['user_id', 'fitur', 'created_at']);
        });

        Schema::create('ai_tutor_sesi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('mapel_id')->nullable()->constrained('mapel')->nullOnDelete();
            $table->string('mode', 12)->default('tanya');
            $table->string('judul', 160);
            $table->boolean('ditandai')->default(false)->index();
            $table->string('alasan_ditandai', 200)->nullable();
            $table->timestamp('terakhir_aktif_pada')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['santri_id', 'created_at']);
        });

        Schema::create('ai_tutor_pesan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_tutor_sesi_id')->constrained('ai_tutor_sesi')->cascadeOnDelete();
            $table->string('peran', 10); // santri|tutor
            $table->text('isi');
            $table->boolean('di_luar_koridor')->default(false);
            $table->string('penyedia', 20)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tur_progres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('skenario', 40);
            $table->unsignedSmallInteger('versi')->default(1);
            $table->string('status', 12); // selesai|dilewati
            $table->unsignedSmallInteger('langkah_terakhir')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'skenario']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tur_progres');
        Schema::dropIfExists('ai_tutor_pesan');
        Schema::dropIfExists('ai_tutor_sesi');
        Schema::dropIfExists('ai_pemakaian');
        Schema::dropIfExists('agent_idempotensi');
        Schema::dropIfExists('agent_log_sesi');
        Schema::dropIfExists('agent_aksi');
        Schema::dropIfExists('agent_token');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 11 (D-121…D-123):
 * - `api_idempotensi`: hasil POST ber-`Idempotency-Key` per token (24 jam) agar kiriman ulang tidak dobel.
 * - `notifications_outbox` kanal `api`: baris yang diambil integrasi (n8n) lewat polling lalu dilaporkan hasilnya.
 * - `webhook_langganan` + `webhook_kiriman`: webhook keluar bertanda tangan HMAC dengan percobaan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_idempotensi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personal_access_token_id')->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('kunci', 255);
            $table->string('metode', 8);
            $table->string('jalur', 255);
            $table->char('hash_permintaan', 64);
            $table->string('status', 8)->default('proses'); // proses|selesai
            $table->unsignedSmallInteger('kode_respons')->nullable();
            $table->longText('badan_respons')->nullable();
            $table->timestamp('kedaluwarsa_pada')->index();
            $table->timestamps();
            $table->unique(['personal_access_token_id', 'kunci'], 'api_idem_token_kunci_unique');
        });

        Schema::table('notifications_outbox', function (Blueprint $table) {
            $table->timestamp('diambil_pada')->nullable()->after('terkirim_pada');
            $table->unsignedBigInteger('diambil_token_id')->nullable()->after('diambil_pada');
            $table->index(['kanal', 'status', 'jadwal_kirim'], 'outbox_kanal_antrean_idx');
        });

        Schema::create('webhook_langganan', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 120);
            $table->string('url', 500);
            $table->text('rahasia'); // terenkripsi (cast encrypted), tidak pernah ditampilkan ulang utuh
            $table->json('event');
            $table->boolean('is_aktif')->default(true);
            $table->unsignedSmallInteger('gagal_beruntun')->default(0);
            $table->timestamp('terakhir_kirim_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('webhook_kiriman', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('webhook_langganan_id')->constrained('webhook_langganan')->cascadeOnDelete();
            $table->string('event', 60);
            $table->json('payload');
            $table->string('status', 10)->default('menunggu'); // menunggu|terkirim|gagal
            $table->unsignedSmallInteger('percobaan')->default(0);
            $table->unsignedSmallInteger('kode_respons')->nullable();
            $table->string('galat', 500)->nullable();
            $table->timestamp('jadwal_kirim')->useCurrent();
            $table->timestamp('terkirim_pada')->nullable();
            $table->timestamps();
            $table->index(['status', 'jadwal_kirim']);
            $table->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_kiriman');
        Schema::dropIfExists('webhook_langganan');
        Schema::table('notifications_outbox', function (Blueprint $table) {
            $table->dropIndex('outbox_kanal_antrean_idx');
            $table->dropColumn(['diambil_pada', 'diambil_token_id']);
        });
        Schema::dropIfExists('api_idempotensi');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jejak audit semua Action yang menulis (SPEC §2 prinsip 2, §14). Tidak pernah diubah/dihapus dari aplikasi.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 10);
            $table->unsignedBigInteger('agent_token_id')->nullable()->index(); // FK ke agent_tokens di Fase 12
            $table->string('action', 150)->index();
            $table->string('risk', 2);
            $table->nullableMorphs('subject');
            $table->unsignedBigInteger('unit_id')->nullable()->index(); // FK ke units di Fase 1
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};

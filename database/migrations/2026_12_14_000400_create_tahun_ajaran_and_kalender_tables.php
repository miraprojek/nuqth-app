<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §7.1: tahun_ajaran (satu aktif per unit) dan kalender_events.
     */
    public function up(): void
    {
        Schema::create('tahun_ajaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->string('nama', 20);
            $table->date('mulai');
            $table->date('selesai');
            $table->unsignedTinyInteger('semester_aktif')->default(1);
            $table->boolean('is_aktif')->default(false);
            $table->timestamp('ditutup_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Hanya satu tahun ajaran aktif per unit, dijamin juga oleh DB (D-018).
            // CASE WHEN dipilih agar portabel ke PostgreSQL (SPEC §3).
            $table->unsignedBigInteger('aktif_unit_id')
                ->nullable()
                ->storedAs('CASE WHEN is_aktif = 1 AND deleted_at IS NULL THEN unit_id ELSE NULL END');

            $table->unique('aktif_unit_id');
            $table->unique(['unit_id', 'nama']);
        });

        Schema::create('kalender_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = berlaku untuk semua unit
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('jenis', 20);
            $table->string('judul', 150);
            $table->text('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tanggal_mulai', 'tanggal_selesai']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kalender_events');
        Schema::dropIfExists('tahun_ajaran');
    }
};

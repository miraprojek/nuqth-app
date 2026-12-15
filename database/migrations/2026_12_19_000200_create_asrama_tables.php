<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 — Asrama (SPEC §6.7, §7.4): gedung, kamar (+ musyrif), riwayat penghuni, presensi malam/subuh,
 * catatan kejadian. Izin pulang memakai alur izin_santri (jenis "pulang") dari Fase 3A (D-065).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asrama_gedung', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = asrama bersama semua unit
            $table->string('nama', 100);
            $table->string('jk', 1)->nullable(); // L|P (null = campuran tidak dibatasi)
            $table->string('keterangan', 255)->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('kamar', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asrama_gedung_id')->constrained('asrama_gedung');
            $table->string('nama', 60);
            $table->string('lantai', 10)->nullable();
            $table->unsignedSmallInteger('kapasitas')->default(10);
            $table->foreignId('musyrif_id')->nullable()->constrained('pegawai')->nullOnDelete();
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['asrama_gedung_id', 'nama']);
        });

        Schema::create('kamar_penghuni', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kamar_id')->constrained('kamar');
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('mulai');
            $table->date('selesai')->nullable();
            $table->string('catatan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['kamar_id', 'selesai']);
            $table->index(['santri_id', 'selesai']);
        });

        Schema::create('presensi_asrama', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kamar_id')->constrained('kamar');
            $table->foreignId('santri_id')->constrained('santri');
            $table->date('tanggal');
            $table->string('sesi', 6); // malam|subuh
            $table->string('status', 10); // hadir|izin|sakit|pulang|alpa
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('izin_santri_id')->nullable()->constrained('izin_santri')->nullOnDelete();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['santri_id', 'tanggal', 'sesi']);
            $table->index(['kamar_id', 'tanggal', 'sesi']);
        });

        Schema::create('kejadian_asrama', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asrama_gedung_id')->constrained('asrama_gedung');
            $table->foreignId('kamar_id')->nullable()->constrained('kamar')->nullOnDelete();
            $table->dateTime('waktu');
            $table->string('jenis', 12); // kesehatan|keamanan|kerusakan|kebersihan|perilaku|lainnya
            $table->string('tingkat', 6)->default('ringan'); // ringan|sedang|berat
            $table->string('judul', 150);
            $table->text('uraian');
            $table->json('santri_ids')->nullable();
            $table->text('tindakan')->nullable();
            $table->string('status', 10)->default('terbuka'); // terbuka|selesai
            $table->foreignId('kasus_bk_id')->nullable(); // FK ditambah di migrasi BK
            $table->foreignId('pelapor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['asrama_gedung_id', 'waktu']);
            $table->index(['status', 'waktu']);
        });
    }

    public function down(): void
    {
        foreach (['kejadian_asrama', 'presensi_asrama', 'kamar_penghuni', 'kamar', 'asrama_gedung'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};

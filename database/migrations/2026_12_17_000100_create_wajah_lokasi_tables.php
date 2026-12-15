<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3B — Kehadiran wajah, lokasi, kiosk, RFID (SPEC §6.4, §7.3, §14 UU PDP):
 * persetujuan wali, embedding wajah, absen wajah/lokasi + antrean persetujuan, perangkat absen,
 * kartu RFID + riwayat tempel, kedatangan santri setelah libur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persetujuan_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('wali_id')->nullable()->constrained('wali')->nullOnDelete();
            $table->string('jenis', 10); // gps|wajah
            $table->string('status', 10); // diberikan|dicabut
            $table->string('cara', 20); // formulir_kertas|portal|lisan_tercatat
            $table->dateTime('berlaku_pada');
            $table->string('catatan', 255)->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Riwayat: baris terbaru per santri+jenis adalah yang berlaku.
            $table->index(['santri_id', 'jenis', 'id']);
        });

        // Biometrik: SENGAJA tanpa soft delete — dicabut/dihapus = hapus permanen (D-041).
        Schema::create('face_embeddings', function (Blueprint $table) {
            $table->id();
            $table->string('person_type', 10); // santri|pegawai
            $table->unsignedBigInteger('person_id');
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->text('vector'); // encrypted:array, 128 angka
            $table->string('model', 20)->default('faceapi-128');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['person_type', 'person_id']);
            $table->index(['person_type', 'unit_id']);
        });

        Schema::create('perangkat_absen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('nama', 100);
            $table->string('jenis', 15); // kiosk|pembaca_rfid
            $table->string('mode', 12); // harian|kedatangan|pegawai
            $table->char('token_hash', 64)->nullable()->unique();
            $table->char('kode_aktivasi_hash', 64)->nullable()->unique();
            $table->dateTime('kode_aktivasi_kedaluwarsa')->nullable();
            $table->boolean('aktif')->default(true);
            $table->dateTime('terakhir_aktif')->nullable();
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('absensi_wajah', function (Blueprint $table) {
            $table->id();
            $table->string('person_type', 10);
            $table->unsignedBigInteger('person_id');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('perangkat_id')->nullable()->constrained('perangkat_absen')->nullOnDelete();
            $table->dateTime('waktu');
            $table->string('tujuan', 12); // masuk|pulang|harian|kedatangan
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedInteger('akurasi_m')->nullable();
            $table->boolean('di_geofence')->nullable(); // null = lokasi tidak dipakai (kiosk)
            $table->string('nama_geofence', 100)->nullable();
            $table->unsignedInteger('jarak_m')->nullable();
            $table->decimal('skor_kemiripan', 6, 4)->nullable(); // jarak Euclid, makin kecil makin mirip
            $table->boolean('flag_fakegps')->default(false);
            $table->json('alasan_fakegps')->nullable();
            $table->string('foto_bukti', 255)->nullable(); // disk privat, hanya bila di luar geofence/curiga
            $table->string('keterangan', 255)->nullable();
            $table->string('status_persetujuan', 10); // otomatis|menunggu|disetujui|ditolak
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diputuskan_pada')->nullable();
            $table->string('alasan_tolak', 255)->nullable();
            $table->foreignId('absensi_pegawai_id')->nullable()->constrained('absensi_pegawai')->nullOnDelete();
            $table->string('kanal', 10)->default('web');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['person_type', 'person_id', 'waktu']);
            $table->index(['status_persetujuan', 'waktu']);
            $table->index(['unit_id', 'waktu']);
        });

        Schema::create('rfid_cards', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 32)->unique(); // heksadesimal/desimal huruf besar tanpa pemisah
            $table->string('pemilik_type', 10); // santri|pegawai
            $table->unsignedBigInteger('pemilik_id');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('status', 10)->default('aktif'); // aktif|hilang|nonaktif
            $table->date('diberikan_pada')->nullable();
            $table->string('keterangan', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['pemilik_type', 'pemilik_id']);
        });

        // Satu kartu aktif per pemilik, dijamin DB (pola D-018).
        DB::statement("ALTER TABLE rfid_cards ADD COLUMN aktif_pemilik VARCHAR(40) GENERATED ALWAYS AS (CASE WHEN status = 'aktif' AND deleted_at IS NULL THEN CONCAT(pemilik_type, ':', pemilik_id) END) STORED");
        DB::statement('ALTER TABLE rfid_cards ADD UNIQUE INDEX rfid_cards_aktif_pemilik_unique (aktif_pemilik)');

        // Log tempel: tidak diubah/dihapus.
        Schema::create('rfid_taps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perangkat_id')->constrained('perangkat_absen');
            $table->foreignId('rfid_card_id')->nullable()->constrained('rfid_cards')->nullOnDelete();
            $table->string('uid', 32);
            $table->string('pemilik_type', 10)->nullable();
            $table->unsignedBigInteger('pemilik_id')->nullable();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->dateTime('waktu');
            $table->string('hasil', 16); // absen_harian|kedatangan|pegawai_masuk|pegawai_pulang|sudah_tercatat|ditolak
            $table->string('alasan', 255)->nullable();
            $table->nullableMorphs('ref');
            $table->timestamps();

            $table->index(['perangkat_id', 'waktu']);
            $table->index(['uid', 'waktu']);
            $table->index(['pemilik_type', 'pemilik_id', 'waktu']);
        });

        Schema::create('kedatangan_santri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri');
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('kalender_event_id')->constrained('kalender_events');
            $table->dateTime('waktu_datang');
            $table->boolean('terlambat')->default(false);
            $table->string('metode', 10)->default('manual'); // manual|qr|rfid|wajah
            $table->foreignId('perangkat_id')->nullable()->constrained('perangkat_absen')->nullOnDelete();
            $table->string('keterangan', 255)->nullable();
            $table->string('kanal', 10)->default('web');
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['santri_id', 'kalender_event_id']);
            $table->index(['kalender_event_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kedatangan_santri');
        Schema::dropIfExists('rfid_taps');
        Schema::dropIfExists('rfid_cards');
        Schema::dropIfExists('absensi_wajah');
        Schema::dropIfExists('perangkat_absen');
        Schema::dropIfExists('face_embeddings');
        Schema::dropIfExists('persetujuan_data');
    }
};

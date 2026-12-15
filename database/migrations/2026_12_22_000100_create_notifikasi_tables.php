<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §7.7 & §10 (Fase 8): konfigurasi 18 jenis notifikasi bawaan, perangkat WhatsApp (broadcast/OTP + cadangan),
     * `notifications_outbox` (semua kanal lewat outbox + antrean), dan langganan Web Push (VAPID).
     */
    public function up(): void
    {
        Schema::create('notifikasi_jenis', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 40)->unique();
            $table->string('nama', 120);
            $table->string('deskripsi', 500)->nullable();
            $table->string('penerima', 60); // ringkasan sasaran: wali|staf|alumni|pengguna
            $table->boolean('aktif')->default(true);
            $table->json('kanal'); // ["wa","inapp","push","email"]
            $table->string('prioritas', 10)->default('normal'); // normal|tinggi (tinggi menembus jam tenang)
            $table->text('templat');
            $table->unsignedSmallInteger('bundel_menit')->nullable(); // mis. nilai baru dibundel 1–3 jam
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('wa_devices', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->string('peran', 12); // broadcast|otp
            $table->string('driver', 12); // log|gateway|fonnte
            $table->string('url', 255)->nullable(); // gateway self-hosted
            $table->text('api_key')->nullable(); // encrypted, tidak pernah ditampilkan ulang utuh
            $table->string('nomor', 20)->nullable(); // nomor pengirim (E.164)
            $table->unsignedTinyInteger('urutan')->default(1); // 1 = utama, 2+ = cadangan
            $table->unsignedSmallInteger('batas_per_menit')->default(20);
            $table->boolean('aktif')->default(true);
            $table->string('status_terakhir', 20)->nullable();
            $table->timestamp('diperiksa_pada')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['peran', 'aktif', 'urutan']);
        });

        Schema::create('notifications_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 40);
            $table->string('kanal', 10); // wa|inapp|push|email
            $table->string('jalur', 12)->default('broadcast'); // broadcast|otp (perangkat WA)
            $table->string('tujuan', 191); // nomor E.164 / email / id user — dimasking di tampilan
            $table->foreignId('tujuan_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('penerima_nama', 150)->nullable();
            $table->string('subjek', 191)->nullable();
            $table->text('isi');
            $table->string('tautan', 255)->nullable();
            $table->string('prioritas', 10)->default('normal');
            $table->string('status', 12)->default('menunggu'); // menunggu|terkirim|gagal|dilewati
            $table->unsignedTinyInteger('percobaan')->default(0);
            $table->timestamp('jadwal_kirim')->useCurrent();
            $table->timestamp('terkirim_pada')->nullable();
            $table->string('error', 500)->nullable();
            $table->boolean('mode_uji')->default(false);
            $table->string('tujuan_asli', 40)->nullable(); // mode uji: tujuan sebenarnya (tersamar)
            $table->boolean('ditunda_jam_tenang')->default(false);
            $table->foreignId('wa_device_id')->nullable()->constrained('wa_devices')->nullOnDelete();
            $table->string('ref_penyedia', 100)->nullable();
            $table->string('kunci_unik', 191)->nullable()->unique(); // cegah kirim ganda (mis. pengingat H-3 tagihan #12)
            $table->string('bundel_kunci', 191)->nullable()->index(); // gabungkan pesan sejenis (nilai baru)
            $table->string('sumber_type', 60)->nullable();
            $table->unsignedBigInteger('sumber_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'jadwal_kirim'], 'outbox_antrean_idx');
            $table->index(['jenis', 'mode_uji', 'created_at'], 'outbox_uji_idx');
            $table->index(['sumber_type', 'sumber_id'], 'outbox_sumber_idx');
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('p256dh', 255)->nullable();
            $table->string('auth', 255)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('notifications_outbox');
        Schema::dropIfExists('wa_devices');
        Schema::dropIfExists('notifikasi_jenis');
    }
};

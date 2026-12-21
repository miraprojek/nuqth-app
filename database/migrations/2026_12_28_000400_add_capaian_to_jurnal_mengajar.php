<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12B (D-142): jurnal mengajar mencatat butir silabus, ketercapaian, dan foto berstempel GPS + waktu server. */
    public function up(): void
    {
        Schema::table('jurnal_mengajar', function (Blueprint $table) {
            $table->string('rombel_label', 80)->nullable()->after('kelas_id'); // terkunci dari slot jadwal
            $table->unsignedTinyInteger('semester')->nullable()->after('tanggal');
            $table->foreignId('rencana_ajar_id')->nullable()->after('materi')->constrained('rencana_ajar')->nullOnDelete();
            $table->string('ketercapaian', 8)->nullable()->after('rencana_ajar_id'); // tuntas|sebagian|belum
            $table->string('foto', 150)->nullable()->after('catatan'); // disk privat
            $table->dateTime('foto_waktu')->nullable()->after('foto'); // jam server
            $table->decimal('latitude', 10, 7)->nullable()->after('foto_waktu');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->unsignedInteger('akurasi_m')->nullable()->after('longitude');
            $table->unsignedInteger('jarak_m')->nullable()->after('akurasi_m'); // null = koordinat pondok belum diatur
            $table->index(['semester', 'kelas_id']);
        });

        // Jurnal lama: semester menurut bulan (Juli–Desember Ganjil, Januari–Juni Genap).
        DB::table('jurnal_mengajar')->update(['semester' => DB::raw('CASE WHEN MONTH(tanggal) >= 7 THEN 1 ELSE 2 END')]);

        Schema::create('jurnal_mengajar_butir', function (Blueprint $table) {
            $table->foreignId('jurnal_mengajar_id')->constrained('jurnal_mengajar')->cascadeOnDelete();
            $table->foreignId('silabus_butir_id')->constrained('silabus_butir')->cascadeOnDelete();
            $table->primary(['jurnal_mengajar_id', 'silabus_butir_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jurnal_mengajar_butir');

        Schema::table('jurnal_mengajar', function (Blueprint $table) {
            $table->dropForeign(['rencana_ajar_id']);
            $table->dropIndex(['semester', 'kelas_id']);
            $table->dropColumn(['rombel_label', 'semester', 'rencana_ajar_id', 'ketercapaian', 'foto', 'foto_waktu', 'latitude', 'longitude', 'akurasi_m', 'jarak_m']);
        });
    }
};

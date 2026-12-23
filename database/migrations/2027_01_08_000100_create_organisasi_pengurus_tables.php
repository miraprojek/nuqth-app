<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tahap 12G-1 (D-219…D-223): divisi, tupoksi, masa khidmat, penugasan pengurus, sasaran dan konfirmasi SOP. Aditif. */
    public function up(): void
    {
        $pembuat = function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('divisi', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained(); // null = pondok
            $table->string('nama', 150);
            $table->unsignedSmallInteger('urutan')->default(0);
            $pembuat($table);
            $table->softDeletes();
        });

        // Kolom user_id, nama_pejabat, nomor_sk, mulai, dan selesai dibiarkan sebagai data lama; pejabat kini di penugasan_pengurus.
        Schema::table('struktur_organisasi', function (Blueprint $table) {
            $table->foreignId('divisi_id')->nullable()->after('unit_id')->constrained('divisi');
            $table->string('cakupan', 10)->default('umum')->after('jabatan'); // umum|ikhwan|akhwat
            $table->unsignedSmallInteger('formasi')->default(1)->after('cakupan');
            $table->json('tupoksi')->nullable()->after('urutan');
        });

        Schema::create('masa_khidmat', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->string('nama', 100);
            $table->date('mulai_at');
            $table->date('selesai_at')->nullable(); // hanya kosong pada "Data awal" hasil pemindahan
            $table->string('status', 10)->default('rencana'); // rencana|aktif|selesai
            $table->string('kunci_aktif', 20)->nullable()->unique(); // "pondok" atau "unit-N" selama aktif
            $pembuat($table);
            $table->softDeletes();
            $table->index(['unit_id', 'status']);
        });

        Schema::create('penugasan_pengurus', function (Blueprint $table) use ($pembuat) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->foreignId('masa_khidmat_id')->constrained('masa_khidmat');
            $table->foreignId('struktur_organisasi_id')->constrained('struktur_organisasi');
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->boolean('is_utama')->default(false);
            $table->date('mulai_at');
            $table->date('selesai_at')->nullable();
            $table->string('status', 10)->default('aktif'); // aktif|diganti|dicabut
            $table->string('alasan', 255)->nullable();
            $table->foreignId('menggantikan_id')->nullable()->constrained('penugasan_pengurus');
            $table->string('nomor_sk', 100)->nullable();
            $table->string('keterangan', 150)->nullable();
            $table->string('kunci_aktif', 60)->nullable()->unique(); // masa-jabatan-pegawai selama aktif
            $table->string('kunci_utama', 40)->nullable()->unique(); // masa-pegawai selama aktif dan utama
            $pembuat($table);
            $table->softDeletes();
            $table->index(['pegawai_id', 'status']);
        });

        Schema::table('sop', fn (Blueprint $table) => $table->string('alasan_cabut', 255)->nullable()->after('status'));
        Schema::table('sop_versi', fn (Blueprint $table) => $table->string('berkas', 255)->nullable()->after('isi')); // PDF di disk privat

        Schema::create('sop_sasaran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sop_id')->constrained('sop')->cascadeOnDelete();
            $table->foreignId('divisi_id')->nullable()->constrained('divisi');
            $table->foreignId('struktur_organisasi_id')->nullable()->constrained('struktur_organisasi');
            $table->unique(['sop_id', 'divisi_id']);
            $table->unique(['sop_id', 'struktur_organisasi_id']);
        });

        Schema::create('sop_konfirmasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sop_versi_id')->constrained('sop_versi');
            $table->foreignId('pegawai_id')->constrained('pegawai');
            $table->dateTime('dikonfirmasi_at');
            $table->unique(['sop_versi_id', 'pegawai_id']);
        });

        $this->pindahkanPejabat();
    }

    /** Pejabat lama yang punya data pegawai menjadi penugasan di masa khidmat "Data awal" per unit. */
    private function pindahkanPejabat(): void
    {
        $lama = DB::table('struktur_organisasi as s')->join('pegawai as p', 'p.user_id', '=', 's.user_id')
            ->whereNull('s.deleted_at')->whereNull('p.deleted_at')->where('p.is_aktif', true)
            ->orderBy('s.urutan')->orderBy('s.id')
            ->get(['s.id', 's.unit_id', 's.nomor_sk', 's.mulai', 's.selesai', 's.created_at', 'p.id as pegawai_id']);

        foreach ($lama->groupBy(fn (object $s): string => $s->unit_id === null ? 'pondok' : 'unit-'.$s->unit_id) as $kunci => $baris) {
            $awal = fn (object $s): string => substr((string) ($s->mulai ?? $s->created_at ?? now()), 0, 10);
            $masa = DB::table('masa_khidmat')->insertGetId([
                'unit_id' => $baris[0]->unit_id, 'nama' => 'Data awal', 'mulai_at' => $baris->map($awal)->min(), 'status' => 'aktif', 'kunci_aktif' => $kunci,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $sudah = [];

            foreach ($baris as $s) {
                $utama = ! isset($sudah[$s->pegawai_id]);
                $sudah[$s->pegawai_id] = true;
                DB::table('penugasan_pengurus')->insert([
                    'unit_id' => $s->unit_id, 'masa_khidmat_id' => $masa, 'struktur_organisasi_id' => $s->id, 'pegawai_id' => $s->pegawai_id, 'is_utama' => $utama,
                    'mulai_at' => $awal($s), 'selesai_at' => $s->selesai, 'nomor_sk' => $s->nomor_sk, 'status' => 'aktif',
                    'kunci_aktif' => "{$masa}-{$s->id}-{$s->pegawai_id}", 'kunci_utama' => $utama ? "{$masa}-{$s->pegawai_id}" : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['sop_konfirmasi', 'sop_sasaran', 'penugasan_pengurus', 'masa_khidmat'] as $tabel) {
            Schema::dropIfExists($tabel);
        }

        Schema::table('sop_versi', fn (Blueprint $table) => $table->dropColumn('berkas'));
        Schema::table('sop', fn (Blueprint $table) => $table->dropColumn('alasan_cabut'));
        Schema::table('struktur_organisasi', function (Blueprint $table) {
            $table->dropConstrainedForeignId('divisi_id');
            $table->dropColumn(['cakupan', 'formasi', 'tupoksi']);
        });
        Schema::dropIfExists('divisi');
    }
};

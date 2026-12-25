<?php

namespace App\Console\Commands;

use App\Support\Cadangan\ArsipCadangan;
use App\Support\Cadangan\CadanganGagal;
use Illuminate\Console\Command;

/** Kedua target wajib ditulis: tidak ada nilai bawaan yang bisa menimpa data yang sedang dipakai. */
final class CadanganPulihkan extends Command
{
    protected $signature = 'cadangan:pulihkan
        {arsip : Jalur berkas .nqc}
        {--basis-data= : Basis data kosong tujuan}
        {--folder= : Folder kosong tujuan; berkas masuk ke subfolder privat dan publik}';

    protected $description = 'Pulihkan backup ke basis data dan folder yang kosong';

    public function handle(ArsipCadangan $arsip): int
    {
        if (blank($this->option('basis-data')) || blank($this->option('folder'))) {
            $this->error('Isi --basis-data dan --folder. Keduanya harus kosong.');

            return self::INVALID;
        }

        $mulai = microtime(true);

        try {
            $h = $arsip->pulihkan((string) $this->argument('arsip'), (string) $this->option('basis-data'), rtrim((string) $this->option('folder'), '/\\'));
        } catch (CadanganGagal $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($h['tanpa_checksum']) {
            $this->warn('Berkas .sha256 tidak ada di sebelah arsip. Keutuhan tetap diperiksa lewat enkripsi dan manifes.');
        }

        $this->info('Pemulihan selesai dalam '.round(microtime(true) - $mulai, 1)." detik: {$h['tabel']} tabel dan {$h['berkas']} berkas dari backup {$h['dibuat']}. Jumlah baris dan SHA-256 cocok.");
        $this->line('Lanjutkan langkah di docs/RESTORE.md untuk memakai hasilnya.');

        return self::SUCCESS;
    }
}

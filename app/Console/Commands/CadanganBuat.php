<?php

namespace App\Console\Commands;

use App\Agent\Actor;
use App\Agent\AuditLogger;
use App\Support\Cadangan\ArsipCadangan;
use App\Support\Cadangan\CadanganGagal;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

final class CadanganBuat extends Command
{
    protected $signature = 'cadangan:buat {--jenis=harian : harian atau mingguan}';

    protected $description = 'Buat backup terenkripsi (basis data, berkas privat, berkas publik)';

    public function handle(ArsipCadangan $arsip, AuditLogger $audit): int
    {
        $jenis = (string) $this->option('jenis');

        if (! in_array($jenis, ArsipCadangan::JENIS, true)) {
            $this->error('Jenis harus harian atau mingguan.');

            return self::INVALID;
        }

        $mulai = microtime(true);

        try {
            $h = $arsip->buat($jenis);
        } catch (CadanganGagal $e) {
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $detik = round(microtime(true) - $mulai, 1);
        $audit->catatAkses('sistem.cadangan', 'Backup dibuat', Actor::system(), ['jenis' => $jenis, 'arsip' => basename($h['jalur']), 'berkas' => $h['berkas'], 'tabel' => $h['tabel'], 'luar' => $h['luar'] !== null]);
        $this->info("Backup {$jenis} selesai dalam {$detik} detik: {$h['jalur']} (".Number::fileSize($h['ukuran'], 1).", {$h['tabel']} tabel, {$h['berkas']} berkas).");
        $this->line($h['luar'] === null ? 'Salinan luar: tidak diatur (CADANGAN_FOLDER_LUAR kosong).' : "Salinan luar: {$h['luar']}");

        if ($h['dihapus'] > 0) {
            $this->line("{$h['dihapus']} arsip lama dihapus sesuai retensi.");
        }

        return self::SUCCESS;
    }
}

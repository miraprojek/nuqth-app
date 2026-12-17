<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;

final class RekapMingguanMudir extends PromptAgent
{
    protected string $name = 'rekap_mingguan_mudir';

    protected string $description = 'Rekap mingguan untuk mudir: Rapor Pondok, kehadiran 7 hari, tahfidz tertinggal, tunggakan, disiplin.';

    protected function langkah(Request $request): array
    {
        return ['rapor_pondok (limit 2) untuk tren.', 'absensi_rekap 7 hari terakhir.', 'tahfidz_santri_tertinggal.',
            'tagihan_tunggakan (bila skop keuangan:read).', 'bk_ringkasan_disiplin hari=7 (bila skop bk:read; data sensitif, sajikan agregat saja).',
            'Tutup dengan 3 rekomendasi tindak lanjut tanpa mengeksekusi apa pun.'];
    }
}

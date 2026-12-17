<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;

final class BriefPagi extends PromptAgent
{
    protected string $name = 'brief_pagi';

    protected string $description = 'Susun brief pagi untuk pimpinan/staf: angka hari ini, pekerjaan menunggu, kelas belum diabsen, santri di luar pondok.';

    protected function langkah(Request $request): array
    {
        return ['Panggil sistem_whoami dan kalender_hari_ini.', 'Panggil dasbor_ringkasan dan antrean_kerja.',
            'Bila skop ada: absensi_kelas_belum_diabsen dan asrama_izin_pulang_aktif.',
            'Tulis brief ≤ 10 butir, angka dulu, tandai yang berlampu merah.'];
    }
}

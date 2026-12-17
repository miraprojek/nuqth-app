<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;

final class PersiapanRapor extends PromptAgent
{
    protected string $name = 'persiapan_rapor';

    protected string $description = 'Periksa kesiapan rapor semester aktif dan daftar yang masih kurang per kelas.';

    protected function langkah(Request $request): array
    {
        return ['rapor_status_kesiapan untuk semua kelas.', 'nilai_rekap untuk kelas yang belum siap.',
            'Daftar mapel tanpa penilaian final + jumlah santri di bawah KKM.',
            'Jangan memfinalkan/menerbitkan rapor: itu tindakan manusia di panel.'];
    }
}

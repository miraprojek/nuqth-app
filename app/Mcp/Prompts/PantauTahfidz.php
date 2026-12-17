<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Prompts\Argument;

final class PantauTahfidz extends PromptAgent
{
    protected string $name = 'pantau_tahfidz';

    protected string $description = 'Pantau capaian tahfidz satu kelas/halaqah dan siapkan catatan untuk musyrif.';

    public function arguments(): array
    {
        return [new Argument('kelas_id', 'Id kelas (opsional).')];
    }

    protected function langkah(Request $request): array
    {
        return ['tahfidz_santri_tertinggal'.($request->get('kelas_id') ? ' kelas_id='.$request->get('kelas_id') : '').'.',
            'tahfidz_progres untuk 3 santri paling tertinggal.',
            'Susun catatan untuk musyrif: siapa, seberapa jauh dari target, setoran terakhir, saran murajaah.',
            'Setoran baru dicatat dengan tahfidz_catat_setoran hanya dari data penguji yang diberikan pengguna.'];
    }
}

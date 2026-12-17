<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Prompts\Argument;

final class PenagihanBulanan extends PromptAgent
{
    protected string $name = 'penagihan_bulanan';

    protected string $description = 'Siapkan penagihan bulanan: pratinjau tagihan massal, ajukan penerbitan (R2), lalu draf pengingat ke wali.';

    public function arguments(): array
    {
        return [new Argument('periode', 'Periode tagihan, mis. 2027-01.', true)];
    }

    protected function langkah(Request $request): array
    {
        $periode = (string) $request->get('periode', 'bulan ini');

        return ["tagihan_draf_massal untuk periode {$periode}; laporkan jumlah & total rupiah.",
            'Bila sesuai: tagihan_terbitkan dengan alasan → menunggu persetujuan bendahara (jangan diulang).',
            'tagihan_tunggakan untuk daftar wali yang perlu diingatkan.',
            'pengumuman_draf pengingat (target_wali=true); pengumuman_terbitkan hanya bila diminta, dan itu R2.'];
    }
}

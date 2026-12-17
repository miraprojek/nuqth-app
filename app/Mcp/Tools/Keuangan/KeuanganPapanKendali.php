<?php

namespace App\Mcp\Tools\Keuangan;

use App\Checkers\Keuangan\HasilPemeriksaan;
use App\Checkers\Keuangan\PapanKendali;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Support\AksesUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class KeuanganPapanKendali extends AgentTool
{
    protected string $name = 'keuangan_papan_kendali';

    protected string $scope = 'keuangan:read';

    /** @var list<string> */
    protected array $izin = ['keuangan.view'];

    protected string $description = 'Papan kendali keuangan: pemeriksaan kesehatan pembukuan (lampu hijau/kuning/merah + pesan), mis. selisih subledger, periode belum ditutup. Hanya untuk token tanpa batas unit.';

    protected function parameter(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        if (AksesUnit::ids($konteks->actor) !== null) {
            return HasilTool::ditolak('cakupan', 'Papan kendali mencakup pembukuan seluruh pondok; token dengan batas unit tidak dapat membacanya.');
        }

        $hasil = array_map(fn (HasilPemeriksaan $h): array => ['kunci' => $h->kunci, 'judul' => $h->judul, 'kategori' => $h->kategori,
            'lampu' => $h->lampu->value, 'pesan' => $h->pesan], app(PapanKendali::class)->jalankan());

        return HasilTool::ok($hasil, warnings: collect($hasil)->where('lampu', 'merah')->isEmpty() ? [] : ['Ada pemeriksaan berlampu merah.']);
    }
}

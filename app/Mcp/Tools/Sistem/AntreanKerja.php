<?php

namespace App\Mcp\Tools\Sistem;

use App\Checkers\HasilKerja;
use App\Checkers\PenandaKerja;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AntreanKerja extends AgentTool
{
    protected string $name = 'antrean_kerja';

    protected string $scope = 'antrean:read';

    protected string $description = 'Daftar "yang perlu dikerjakan" (checker lampu lalu lintas) sesuai izin efektif token: kelas belum diabsen, bukti transfer menunggu, tiket belum dijawab, dll.';

    protected function parameter(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $kerja = array_map(fn (HasilKerja $h): array => ['kunci' => $h->key, 'judul' => $h->title, 'jumlah' => $h->jumlah, 'lampu' => $h->lampu->value],
            app(PenandaKerja::class)->untuk($konteks->actor));

        return HasilTool::ok($kerja, nextSteps: $kerja === [] ? ['Tidak ada pekerjaan menunggu.'] : ['Ambil rincian lewat tool domain terkait (mis. bukti_transfer_menunggu, tiket_daftar_belum_dijawab).']);
    }
}

<?php

namespace App\Mcp\Tools\Potensi;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Queries\Potensi\RekapPotensi;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** Pasangan butir dengan dimensinya tidak dikirim, karena itu sama dengan membuka kode dimensi butir. */
final class PotensiKualitasInstrumen extends AgentTool
{
    protected string $name = 'potensi_kualitas_instrumen';

    protected string $scope = 'potensi:read';

    /** @var list<string> */
    protected array $izin = ['potensi.hasil_semua'];

    protected string $description = 'SENSITIF (diaudit). Kualitas instrumen dari satu sesi: reliabilitas (KR-20/Alpha) per dimensi dan kode butir yang bermasalah. Tanpa teks butir, kunci, dan dimensi butirnya.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['sesi_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        [$sesi, $kelas] = SesiTerjangkau::temukan($konteks, (int) $request->get('sesi_id'));
        $k = RekapPotensi::kualitas($sesi, $kelas);
        $butir = collect($k['dimensi'])->flatMap(fn (array $d): array => $d['butir']);

        return HasilTool::ok(['instrumen' => ['nama' => $sesi->instrumen->nama, 'versi' => $sesi->instrumen->versi, 'status_validasi' => $sesi->instrumen->status_validasi], 'lembar' => $k['n'],
            'dimensi' => array_map(fn (array $d): array => ['nama' => $d['nama'], 'n' => $d['n'], 'reliabilitas' => $d['kr20'], 'tafsir' => $d['tafsir']], $k['dimensi']),
            'butir_bermasalah' => $butir->filter(fn (array $b): bool => $b['catatan'] !== '')->sortBy('kode')->take(50)->map(fn (array $b): array => ['kode' => $b['kode'], 'catatan' => $b['catatan']])->values()->all()]);
    }
}

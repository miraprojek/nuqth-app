<?php

namespace App\Mcp\Tools\Potensi;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Queries\Potensi\RekapPotensi;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** Tanpa jawaban butir dan skor (SPEK-ANALISIS-POTENSI §B9). */
final class PotensiMonitorSesi extends AgentTool
{
    protected string $name = 'potensi_monitor_sesi';

    protected string $scope = 'potensi:read';

    /** @var list<string> */
    protected array $izin = ['potensi.hasil_semua', 'potensi.hasil_kelas'];

    protected string $description = 'SENSITIF (diaudit). Kemajuan pengisian satu sesi angket: jumlah belum, proses, selesai, dan bertanda kualitas, serta nama yang belum mengisi. Tanpa jawaban dan skor.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['sesi_id' => $schema->integer()->required(), 'limit' => $schema->integer()->min(1)->max(50)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        [$sesi, $kelas] = SesiTerjangkau::temukan($konteks, (int) $request->get('sesi_id'));
        $baris = collect(RekapPotensi::monitor($sesi, $kelas));

        return HasilTool::ok(['sesi' => Format::rujukan($sesi), 'status' => $sesi->status->value, 'peserta' => $baris->count(), 'belum' => $baris->where('status', 'BELUM')->count(),
            'proses' => $baris->where('status', 'PROSES')->count(), 'selesai' => $baris->where('status', 'SELESAI')->count(), 'bertanda_kualitas' => $baris->filter(fn (array $b): bool => $b['flag'] !== [])->count(),
            'belum_selesai' => $baris->where('status', '!=', 'SELESAI')->take($this->batas($request, 25, 50))->map(fn (array $b): array => ['santri' => Format::rujukan($b['santri']), 'status' => $b['status']])->values()->all()]);
    }
}

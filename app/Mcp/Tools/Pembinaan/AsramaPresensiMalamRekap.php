<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Api\Format;
use App\Enums\SesiAsrama;
use App\Enums\StatusPresensiAsrama;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Mcp\Tools\Santri\SantriTerjangkau;
use App\Models\Kamar;
use App\Models\PresensiAsrama;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AsramaPresensiMalamRekap extends AgentTool
{
    protected string $name = 'asrama_presensi_malam_rekap';

    protected string $scope = 'asrama:read';

    /** @var list<string> */
    protected array $izin = ['asrama.view'];

    protected string $description = 'Rekap presensi malam asrama satu tanggal (bawaan: hari ini): jumlah per status, kamar yang belum dipresensi, dan santri alpa.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'tanggal' => $schema->string()->format('date'),
            'limit' => $schema->integer()->min(1)->max(50),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $request->validate(['tanggal' => ['nullable', 'date_format:Y-m-d']]);
        $tanggal = (string) ($request->get('tanggal') ?? today()->toDateString());
        $kamar = Kamar::query()->whereHas('gedung')->where('is_aktif', true)->orderBy('nama')->pluck('nama', 'id');
        $presensi = PresensiAsrama::query()->whereIn('kamar_id', $kamar->keys())->whereIn('santri_id', SantriTerjangkau::kueri($konteks)->select('santri.id'))
            ->whereDate('tanggal', $tanggal)->where('sesi', SesiAsrama::Malam->value);
        $status = (clone $presensi)->toBase()->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');

        return HasilTool::ok([
            'tanggal' => $tanggal,
            'per_status' => array_map(fn (StatusPresensiAsrama $s): array => ['status' => $s->value, 'jumlah' => (int) ($status[$s->value] ?? 0)], StatusPresensiAsrama::cases()),
            'kamar' => $kamar->count(),
            'kamar_belum_presensi' => $kamar->except((clone $presensi)->distinct()->pluck('kamar_id')->all())->values()->all(),
            'alpa' => (clone $presensi)->with(['santri', 'kamar'])->where('status', StatusPresensiAsrama::Alpa->value)->limit($this->batas($request, 25, 50))->get()
                ->map(fn (PresensiAsrama $p): array => ['santri' => Format::rujukan($p->santri), 'kamar' => $p->kamar->nama])->all(),
        ]);
    }
}

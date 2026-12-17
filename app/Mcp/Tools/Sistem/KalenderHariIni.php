<?php

namespace App\Mcp\Tools\Sistem;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\KalenderEvent;
use App\Models\Unit;
use App\Queries\HariEfektif;
use App\Support\AksesUnit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class KalenderHariIni extends AgentTool
{
    protected string $name = 'kalender_hari_ini';

    protected string $scope = 'dashboard:read';

    protected string $description = 'Agenda kalender akademik pada tanggal tertentu (bawaan hari ini) dan apakah hari efektif per unit dalam cakupan token.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['tanggal' => $schema->string()->format('date')->description('YYYY-MM-DD (bawaan hari ini).')];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $tanggal = CarbonImmutable::parse((string) ($request->get('tanggal') ?: today()->toDateString()))->startOfDay();
        $ids = AksesUnit::ids($konteks->actor);

        $agenda = KalenderEvent::query()->whereDate('tanggal_mulai', '<=', $tanggal)->whereDate('tanggal_selesai', '>=', $tanggal)
            ->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('unit_id')->orWhereIn('unit_id', $ids)))
            ->orderBy('tanggal_mulai')->get()
            ->map(fn (KalenderEvent $e): array => ['judul' => $e->judul, 'jenis' => $e->jenis->value,
                'mulai' => $e->tanggal_mulai->toDateString(), 'selesai' => $e->tanggal_selesai->toDateString(), 'unit_id' => $e->unit_id])->all();

        $unit = Unit::query()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->get(['id', 'nama']);
        $hari = app(HariEfektif::class);

        return HasilTool::ok([
            'tanggal' => $tanggal->toDateString(),
            'agenda' => $agenda,
            'unit' => $unit->map(fn ($u): array => ['id' => $u->id, 'nama' => $u->nama, 'hari_efektif' => $hari->isEfektif($tanggal, $u->id),
                'alasan' => $hari->alasanTidakEfektif($tanggal, $u->id)])->all(),
        ]);
    }
}

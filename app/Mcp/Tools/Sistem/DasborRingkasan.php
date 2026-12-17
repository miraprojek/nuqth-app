<?php

namespace App\Mcp\Tools\Sistem;

use App\Api\Format;
use App\Enums\StatusKehadiran;
use App\Enums\StatusSantri;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\AbsensiHarian;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\RaporPondokSnapshot;
use App\Models\Santri;
use App\Support\AksesUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;

final class DasborRingkasan extends AgentTool
{
    protected string $name = 'dasbor_ringkasan';

    protected string $scope = 'dashboard:read';

    protected string $description = 'Angka ringkas pondok hari ini dalam cakupan unit token: santri aktif, pegawai aktif, kelas, persentase hadir, dan skor Rapor Pondok terakhir.';

    protected function parameter(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $hariIni = AbsensiHarian::query()->whereDate('tanggal', today())
            ->selectRaw('count(*) as n, sum(case when status in (?, ?) then 1 else 0 end) as h', [StatusKehadiran::Hadir->value, StatusKehadiran::Dispensasi->value])->first();
        $n = (int) ($hariIni?->getAttribute('n') ?? 0);
        $h = (int) ($hariIni?->getAttribute('h') ?? 0);
        $ids = AksesUnit::ids($konteks->actor);
        $snapshot = RaporPondokSnapshot::query()->where('cakupan', $ids === null ? 'semua' : 'unit:'.implode(',', $ids))->latest('tanggal')->first();

        return HasilTool::ok([
            'tanggal' => today()->toDateString(),
            'santri_aktif' => Santri::query()->where('status', StatusSantri::Aktif->value)->count(),
            'pegawai_aktif' => Pegawai::query()->where('is_aktif', true)->count(),
            'kelas_aktif' => Kelas::query()->whereHas('tahunAjaran', fn (Builder $q) => $q->where('is_aktif', true))->count(),
            'absensi_tercatat_hari_ini' => $n,
            'hadir_hari_ini_persen' => $n === 0 ? null : round($h / $n * 100, 1),
            'rapor_pondok' => $snapshot === null ? null : ['tanggal' => Format::tanggal($snapshot->tanggal), 'skor' => $snapshot->skor, 'bidang_cukup' => $snapshot->bidang_cukup],
        ]);
    }
}

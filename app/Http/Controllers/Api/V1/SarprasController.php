<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Sarpras\TanganiKerusakan;
use App\Agent\ActionResult;
use App\Api\Format;
use App\Models\LaporanKerusakan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sarpras: laporan kerusakan (tanpa identitas pelapor) & tindak lanjutnya. */
final class SarprasController extends ApiController
{
    public function laporan(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'sarpras.view');
        $q = $this->kueri($request)->with('ruang')
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($this->filterTeks($request, 'prioritas'), fn (Builder $q, string $p) => $q->where('prioritas', $p))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (LaporanKerusakan $l): array => Format::laporanKerusakan($l));
    }

    public function tangani(Request $request, int $laporan): JsonResponse
    {
        $this->kueri($request)->findOrFail($laporan);

        return $this->jalankan($request, app(TanganiKerusakan::class), ['laporan_kerusakan_id' => $laporan] + $request->except('laporan_kerusakan_id'),
            fn (ActionResult $h): array => Format::laporanKerusakan(LaporanKerusakan::query()->with('ruang')->findOrFail($laporan)), 200);
    }

    /** @return Builder<LaporanKerusakan> */
    private function kueri(Request $request): Builder
    {
        return LaporanKerusakan::query()->whereHas('ruang', fn (Builder $r) => $this->batasiUnit($request, $r, 'unit_id', true));
    }
}

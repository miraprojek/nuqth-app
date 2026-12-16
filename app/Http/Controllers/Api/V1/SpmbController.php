<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Spmb\CatatNilaiTesSpmb;
use App\Agent\ActionResult;
use App\Api\Format;
use App\Models\SpmbGelombang;
use App\Models\SpmbPendaftar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** SPMB: gelombang, pendaftar (tanpa NIK), catat nilai tes. */
final class SpmbController extends ApiController
{
    public function gelombang(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'spmb.view');
        $q = $this->batasiUnit($request, SpmbGelombang::query(), 'unit_id')->with('unit')->withCount('pendaftar')
            ->when($request->input('filter.aktif') !== null, fn (Builder $q) => $q->where('is_aktif', filter_var($request->input('filter.aktif'), FILTER_VALIDATE_BOOL)))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (SpmbGelombang $g): array => Format::gelombang($g));
    }

    public function pendaftar(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'spmb.view');
        $kontak = $this->bolehKontak($request);
        $q = $this->batasiUnit($request, SpmbPendaftar::query(), 'unit_id')->with(['gelombang', 'jalur'])
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($this->filterId($request, 'gelombang_id'), fn (Builder $q, int $id) => $q->where('spmb_gelombang_id', $id))
            ->when($this->cari($request), fn (Builder $q, string $c) => $q->where(fn (Builder $w) => $w->where('nomor', $c)->orWhere('nama', 'like', "%{$c}%")))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (SpmbPendaftar $p): array => Format::pendaftar($p, $kontak));
    }

    public function catatNilai(Request $request, int $pendaftar): JsonResponse
    {
        return $this->jalankan($request, app(CatatNilaiTesSpmb::class), ['spmb_pendaftar_id' => $pendaftar] + $request->except('spmb_pendaftar_id'),
            fn (ActionResult $h): array => Format::pendaftar(SpmbPendaftar::query()->with(['gelombang', 'jalur'])->findOrFail($pendaftar), $this->bolehKontak($request)), 200);
    }
}

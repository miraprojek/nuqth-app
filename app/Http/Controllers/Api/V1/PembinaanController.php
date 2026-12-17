<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Absensi\AjukanIzinSantri;
use App\Actions\Tahfidz\CatatSetoranHafalan;
use App\Agent\ActionResult;
use App\Api\Format;
use App\Models\IzinSantri;
use App\Models\Kamar;
use App\Models\Pelanggaran;
use App\Models\SetoranHafalan;
use App\Models\UksKunjungan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pembinaan: tahfidz, izin & kamar asrama, BK (sensitif), UKS (sensitif). */
final class PembinaanController extends ApiController
{
    public function setoran(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'tahfidz.view');
        $q = SetoranHafalan::query()->with('santri')
            ->when($this->filterId($request, 'santri_id'), fn (Builder $q, int $id) => $q->where('santri_id', $id))
            ->when($this->filterId($request, 'halaqah_id'), fn (Builder $q, int $id) => $q->where('halaqah_id', $id))
            ->when($this->filterTanggal($request, 'mulai'), fn (Builder $q, $t) => $q->whereDate('tanggal', '>=', $t))
            ->when($this->filterTanggal($request, 'selesai'), fn (Builder $q, $t) => $q->whereDate('tanggal', '<=', $t))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (SetoranHafalan $s): array => Format::setoran($s));
    }

    public function catatSetoran(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(CatatSetoranHafalan::class), $request->all());
    }

    public function izin(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'izin_santri.view');
        $q = IzinSantri::query()->with('santri')
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($this->filterId($request, 'santri_id'), fn (Builder $q, int $id) => $q->where('santri_id', $id))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (IzinSantri $i): array => Format::izinSantri($i));
    }

    public function ajukanIzin(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(AjukanIzinSantri::class), $request->all(),
            fn (ActionResult $h): array => Format::izinSantri(IzinSantri::query()->withoutGlobalScopes()->with('santri')->findOrFail((int) $h->data['id'])));
    }

    public function kamar(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'asrama.view');
        $q = Kamar::query()->with(['gedung', 'musyrif.user'])->withCount('penghuniAktif')
            ->whereHas('gedung', fn (Builder $g) => $this->batasiUnit($request, $g, 'unit_id', true))
            ->when($this->filterId($request, 'gedung_id'), fn (Builder $q, int $id) => $q->where('asrama_gedung_id', $id))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (Kamar $k): array => Format::kamar($k));
    }

    public function pelanggaran(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'bk.view');
        $q = Pelanggaran::query()->with(['santri', 'kategori'])
            ->when($this->filterId($request, 'santri_id'), fn (Builder $q, int $id) => $q->where('santri_id', $id))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (Pelanggaran $p): array => Format::pelanggaran($p));
    }

    public function uks(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'uks.view');
        $q = UksKunjungan::query()->with('santri')
            ->when($this->filterId($request, 'santri_id'), fn (Builder $q, int $id) => $q->where('santri_id', $id))
            ->when($this->filterTanggal($request, 'tanggal'), fn (Builder $q, $t) => $q->whereDate('waktu_datang', $t))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (UksKunjungan $k): array => Format::kunjunganUks($k));
    }
}

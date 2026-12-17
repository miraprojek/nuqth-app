<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Santri\BuatSantri;
use App\Actions\Santri\UbahSantri;
use App\Agent\ActionResult;
use App\Api\Format;
use App\Models\Santri;
use App\Support\AksesKelas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Santri & wali (skop santri:read / santri:write / wali:read_contact). */
final class SantriController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $q = $this->kueri($request)->with(['unit', 'kelas'])
            ->when($this->filterId($request, 'kelas_id'), fn (Builder $q, int $id) => $q->where('kelas_id', $id))
            ->when($this->filterId($request, 'unit_id'), fn (Builder $q, int $id) => $q->where('unit_id', $id))
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($this->cari($request), fn (Builder $q, string $c) => $q->where(fn (Builder $w) => $w->where('nama', 'like', "%{$c}%")->orWhere('nis', $c)->orWhere('nisn', $c)))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (Santri $s): array => Format::santri($s));
    }

    public function show(Request $request, int $santri): JsonResponse
    {
        $s = $this->kueri($request)->with(['unit', 'kelas', 'wali'])->findOrFail($santri);

        return $this->satu(Format::santriRinci($s, $this->bolehKontak($request)));
    }

    public function store(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(BuatSantri::class), $request->except(['foto']), fn (ActionResult $h): array => $this->segar($h));
    }

    public function update(Request $request, int $santri): JsonResponse
    {
        return $this->jalankan($request, app(UbahSantri::class), ['santri_id' => $santri] + $request->except(['foto', 'santri_id']),
            fn (ActionResult $h): array => $this->segar($h), 200);
    }

    /**
     * Santri yang boleh dilihat Actor: global scope unit + kelas yang diampu bila hanya `santri.view_kelas`.
     *
     * @return Builder<Santri>
     */
    private function kueri(Request $request): Builder
    {
        $this->wajibIzin($request, 'santri.view', 'santri.view_kelas');
        $kelas = AksesKelas::ids($this->actor($request));

        return Santri::query()->when($kelas !== null, fn (Builder $q) => $q->whereIn('kelas_id', $kelas));
    }

    /** @return array<string, mixed> */
    private function segar(ActionResult $hasil): array
    {
        $id = $hasil->subject?->getKey() ?? (is_array($hasil->data) ? ($hasil->data['id'] ?? $hasil->data['santri_id'] ?? null) : null);

        return Format::santri(Santri::query()->withoutGlobalScopes()->with(['unit', 'kelas'])->findOrFail($id));
    }
}

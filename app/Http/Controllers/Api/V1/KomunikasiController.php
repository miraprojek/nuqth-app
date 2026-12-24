<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Cms\SimpanBerita;
use App\Actions\Komunikasi\Bantuan\BalasTiket;
use App\Actions\Komunikasi\Pengumuman\SimpanPengumuman;
use App\Actions\Komunikasi\Pesan\KirimPesan;
use App\Actions\Surat\BuatSuratKeluar;
use App\Agent\ActionResult;
use App\Api\Format;
use App\Models\Berita;
use App\Models\Pengumuman;
use App\Models\Pesan;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\Tiket;
use App\Models\TiketBalasan;
use App\Support\Surat\AksesSurat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Komunikasi: pengumuman (draf), tiket, pesan, surat (draf), berita (draf). Penerbitan tetap oleh manusia. */
final class KomunikasiController extends ApiController
{
    public function pengumuman(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'pengumuman.view');
        $q = $this->batasiUnit($request, Pengumuman::query(), 'unit_id', true)
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))->orderBy('id');

        return $this->koleksi($request, $q, fn (Pengumuman $p): array => Format::pengumuman($p));
    }

    public function simpanPengumuman(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(SimpanPengumuman::class), $request->except('pengumuman_id'),
            fn (ActionResult $h): array => Format::pengumuman(Pengumuman::query()->findOrFail((int) $h->data['id'])));
    }

    public function tiket(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'tiket.view');
        $q = $this->batasiUnit($request, Tiket::query(), 'unit_id', true)->withCount('balasan')
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))->orderBy('id');

        return $this->koleksi($request, $q, fn (Tiket $t): array => Format::tiket($t));
    }

    public function balasTiket(Request $request, int $tiket): JsonResponse
    {
        $this->batasiUnit($request, Tiket::query(), 'unit_id', true)->findOrFail($tiket);

        return $this->jalankan($request, app(BalasTiket::class), ['tiket_id' => $tiket] + $request->except('tiket_id'),
            fn (ActionResult $h): array => Format::balasanTiket(TiketBalasan::query()->findOrFail((int) $h->data['id'])));
    }

    public function kirimPesan(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(KirimPesan::class), $request->all(),
            fn (ActionResult $h): array => Format::pesan(Pesan::query()->findOrFail((int) $h->data['id'])));
    }

    public function suratMasuk(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'surat.view');

        return $this->koleksi($request, AksesSurat::saringRahasia(SuratMasuk::query(), $this->actor($request))->orderBy('id'), fn (SuratMasuk $s): array => Format::suratMasuk($s));
    }

    public function suratKeluar(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'surat.view');
        $q = SuratKeluar::query()->where('jenis_surat', 'umum')->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))->orderBy('id');

        return $this->koleksi($request, $q, fn (SuratKeluar $s): array => Format::suratKeluar($s));
    }

    public function buatSuratKeluar(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(BuatSuratKeluar::class), $request->except('surat_keluar_id'),
            fn (ActionResult $h): array => Format::suratKeluar(SuratKeluar::query()->withoutGlobalScopes()->findOrFail((int) $h->data['id'])));
    }

    public function simpanBerita(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(SimpanBerita::class), $request->except(['berita_id', 'foto_asli']),
            fn (ActionResult $h): array => Format::berita(Berita::query()->findOrFail((int) $h->data['id'])));
    }
}

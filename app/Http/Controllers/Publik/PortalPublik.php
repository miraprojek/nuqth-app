<?php

namespace App\Http\Controllers\Publik;

use App\Actions\Cms\AjukanHapusData;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\KategoriGaleri;
use App\Http\Controllers\Controller;
use App\Models\Berita;
use App\Models\PermintaanHapusData;
use App\Queries\Publik\BerandaPublik;
use App\Support\Publik\Captcha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Portal Publik (Fase 10, D-117; beranda D-250): beranda, detail program (target foto terbang), galeri, berita,
 * privasi & permintaan hapus data. Hanya membaca; penulisan (hapus data) lewat Action dengan Actor::publik().
 */
final class PortalPublik extends Controller
{
    public function __construct(private readonly BerandaPublik $beranda) {}

    /** Pintu masuk operasional (D-250): hanya data nyata, konten contoh tidak pernah tampil di sini. */
    public function beranda(): View
    {
        $data = $this->beranda->data();

        return view('publik.beranda', [
            'galeri' => array_slice([...($data['cadangan']['hero'] ? [] : $data['hero']), ...($data['cadangan']['unggulan'] ? [] : $data['unggulan'])], 0, 8),
            'berita' => $data['berita'],
            'agenda' => $data['agenda'],
            'unit' => BerandaPublik::unit(),
            'spmb' => BerandaPublik::spmb(),
        ]);
    }

    public function program(string $slug): View
    {
        $detail = $this->beranda->detail($slug);
        abort_if($detail === null, 404);

        return view('publik.program', ['d' => $detail]);
    }

    public function galeri(Request $request): View
    {
        $kategori = KategoriGaleri::tryFrom((string) $request->query('kategori'));

        return view('publik.galeri', [
            'kartu' => $this->beranda->semua($kategori),
            'kategori' => $kategori,
            'semuaKategori' => KategoriGaleri::cases(),
        ]);
    }

    public function berita(): View
    {
        return view('publik.berita', [
            'berita' => Berita::query()->terbit()->latest('terbit_pada')->paginate(9),
        ]);
    }

    public function bacaBerita(string $slug): View
    {
        $berita = Berita::query()->terbit()->where('slug', $slug)->firstOrFail();

        return view('publik.berita-baca', [
            'b' => $berita,
            'lain' => Berita::query()->terbit()->whereKeyNot($berita->id)->latest('terbit_pada')->limit(3)->get(),
        ]);
    }

    public function privasi(): View
    {
        return view('publik.privasi');
    }

    public function hapusData(): View
    {
        return view('publik.hapus-data', ['hubungan' => PermintaanHapusData::HUBUNGAN]);
    }

    public function hapusDataKirim(Request $request, ActionRunner $runner): RedirectResponse
    {
        Captcha::periksa($request, 'hapus-data');

        $hasil = $runner->run(app(AjukanHapusData::class), Actor::publik(), $request->only(['nama', 'kontak', 'hubungan', 'alasan']));

        return $hasil->isOk()
            ? redirect()->route('publik.hapus-data')->with('nomor', $hasil->data['nomor'] ?? null)
            : back()->withInput()->withErrors(['alasan' => (string) $hasil->message]);
    }
}

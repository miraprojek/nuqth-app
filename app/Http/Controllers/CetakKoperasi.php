<?php

namespace App\Http\Controllers;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\Santri;
use App\Support\Dokumen\FotoSantriPdf;
use App\Support\FeatureFlags;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Halaman cetak kasir (struk 80 mm, label barcode) dan pas foto konfirmasi santri di kasir (Tahap 12F-1). */
final class CetakKoperasi extends Controller
{
    /** Penjualan tersaring unit lewat global scope; outlet unit lain = 404. */
    public function struk(int $penjualan): View
    {
        $this->pastikan('koperasi.view', 'koperasi.kasir');

        return view('koperasi.struk', ['p' => Penjualan::query()->with(['item', 'outlet', 'kasir', 'santri'])->findOrFail($penjualan)]);
    }

    public function label(Request $request): View
    {
        $this->pastikan('koperasi.view');
        $v = $request->validate(['produk' => ['required', 'string', 'regex:/^\d+(,\d+)*$/', 'max:2000'], 'salinan' => ['nullable', 'integer', 'between:1,100']]);

        return view('koperasi.label', [
            'produk' => Produk::query()->whereKey(array_slice(explode(',', $v['produk']), 0, 200))->orderBy('nama')->get(),
            'salinan' => (int) ($v['salinan'] ?? 1),
        ]);
    }

    /** Foto hanya lewat tautan bertanda tangan yang terbit saat kartu dipindai; tidak pernah masuk state Livewire. */
    public function foto(int $santri): Response
    {
        $this->pastikan('koperasi.kasir');
        $uri = FotoSantriPdf::dataUri(Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail($santri));
        abort_if($uri === null, 404);

        return response((string) base64_decode(substr($uri, (int) strpos($uri, ',') + 1)), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store']);
    }

    private function pastikan(string ...$izin): void
    {
        abort_unless(app(FeatureFlags::class)->enabled('koperasi') && (auth()->user()?->canAny($izin) ?? false), 403);
    }
}

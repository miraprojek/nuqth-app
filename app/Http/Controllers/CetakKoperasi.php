<?php

namespace App\Http\Controllers;

use App\Actions\Koperasi\CetakDokumenKoperasi;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\DokumenVerifikasi;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\Santri;
use App\Models\User;
use App\Queries\Koperasi\LaporanKoperasi;
use App\Support\Dokumen\FotoSantriPdf;
use App\Support\FeatureFlags;
use App\Support\Koperasi\DokumenKoperasi;
use App\Support\Koperasi\EksporKoperasi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Halaman cetak kasir (struk 80 mm, label barcode) dan pas foto konfirmasi santri di kasir (Tahap 12F-1). */
final class CetakKoperasi extends Controller
{
    /** Penjualan tersaring unit lewat global scope; outlet unit lain = 404. */
    public function struk(int $penjualan): View
    {
        $this->pastikan('koperasi.view', 'koperasi.kasir');

        return view('koperasi.struk', ['p' => Penjualan::query()->with(['item', 'outlet', 'kasir', 'santri', 'pegawai.user'])->findOrFail($penjualan)]);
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

    /** PDF resmi ber-QR (shift, PO, opname, SHU) dari isi beku; hak, unit, dan audit lewat `CetakDokumenKoperasi`. */
    public function dokumen(Request $request, DokumenKoperasi $dokumen, string $jenis, int $id): Response
    {
        $hasil = $this->catat($request, ['jenis' => $jenis, 'id' => $id]);
        abort_unless($hasil->isOk(), 404, (string) $hasil->message);
        $m = DokumenKoperasi::cari($jenis, $id);

        return UnduhIjazah::kirim($dokumen->pdf($jenis, $m, DokumenVerifikasi::query()->withoutGlobalScopes()->findOrFail($hasil->data['dokumen_id'])), 'application/pdf',
            DokumenKoperasi::JENIS[$jenis]['nama'].'-'.Str::slug($m->nomor).'.pdf');
    }

    public function ekspor(Request $request, string $jenis): BinaryFileResponse
    {
        $v = $request->only(['dari', 'sampai']);
        $this->catat($request, ['jenis' => $jenis, ...$v]);

        return response()->download(EksporKoperasi::buat($jenis, $v['dari'], $v['sampai']), "koperasi-{$jenis}-{$v['dari']}-{$v['sampai']}.xlsx")->deleteFileAfterSend();
    }

    /** Laporan berjalan (D-215): PDF berkop tanpa QR, atau Excel. */
    public function laporan(Request $request, DokumenKoperasi $dokumen, string $format): Response|BinaryFileResponse
    {
        $v = $request->only(['dari', 'sampai', 'unit_id', 'outlet_id']);
        $this->catat($request, ['jenis' => 'laporan', 'format' => $format, 'dari' => null, ...$v]);
        $unitId = filled($v['unit_id'] ?? null) ? (int) $v['unit_id'] : null;
        $l = LaporanKoperasi::untuk($v['dari'], $v['sampai'], $unitId, filled($v['outlet_id'] ?? null) ? (int) $v['outlet_id'] : null);
        $nama = "laporan-koperasi-{$v['dari']}-{$v['sampai']}";

        return $format === 'xlsx' ? response()->download(EksporKoperasi::laporan($l), $nama.'.xlsx')->deleteFileAfterSend()
            : UnduhIjazah::kirim($dokumen->laporan($l, $unitId), 'application/pdf', $nama.'.pdf');
    }

    /** @param  array<string, mixed>  $input */
    private function catat(Request $request, array $input): ActionResult
    {
        /** @var User $user */
        $user = $request->user();

        try {
            return app(ActionRunner::class)->run(app(CetakDokumenKoperasi::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), $input);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak membuka dokumen ini.');
        }
    }

    private function pastikan(string ...$izin): void
    {
        abort_unless(app(FeatureFlags::class)->enabled('koperasi') && (auth()->user()?->canAny($izin) ?? false), 403);
    }
}

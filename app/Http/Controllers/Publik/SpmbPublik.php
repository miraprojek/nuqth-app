<?php

namespace App\Http\Controllers\Publik;

use App\Actions\Spmb\AturSandiDariTautan;
use App\Actions\Spmb\DaftarSpmb;
use App\Actions\Spmb\UnggahDokumenSpmb;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\HubunganWali;
use App\Http\Controllers\Controller;
use App\Models\SpmbDokumen;
use App\Models\SpmbGelombang;
use App\Models\SpmbJalur;
use App\Models\SpmbPendaftar;
use App\Models\TautanSandi;
use App\Support\AksesUnit;
use App\Support\Dokumen\DokumenLayanan;
use App\Support\Publik\Captcha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * SPMB publik (SPEC §6.2, §11): formulir bertahap ramah HP, bukti pendaftaran (HTML + PDF bertanda tangan), cek status
 * kelulusan (nomor + tanggal lahir), unggah perbaikan berkas, atur sandi akun portal. Penulisan lewat Action dengan
 * Actor::publik(); berkas di disk privat `local`. Berkas untuk panitia hanya lewat URL bertanda tangan sementara.
 */
final class SpmbPublik extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function formulir(Request $request): View|RedirectResponse
    {
        if ($request->query('tujuan') === 'status') {
            return redirect()->route('spmb.status');
        }

        $gelombang = SpmbGelombang::query()->terbuka()->with(['jalur' => fn ($q) => $q->where('is_aktif', true), 'unit'])->orderBy('tutup')->get();

        return view('publik.spmb.daftar', [
            'gelombang' => $gelombang,
            'jalur' => SpmbJalur::query()->where('is_aktif', true)->orderBy('nama')->get(),
            'hubungan' => HubunganWali::cases(),
            'awal' => [
                'gelombang' => $request->query('gelombang') ?? $gelombang->firstWhere('unit_id', (int) $request->query('unit'))?->id,
                'jalur' => $request->query('jalur'),
                'tipe_asrama' => $request->query('tipe_asrama'),
            ],
        ]);
    }

    public function kirim(Request $request): RedirectResponse
    {
        Captcha::periksa($request, 'spmb');
        $request->validate(['berkas' => ['nullable', 'array'], 'berkas.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120']],
            ['berkas.*.max' => 'Ukuran berkas maksimal 5 MB.', 'berkas.*.mimes' => 'Berkas harus PDF, JPG, PNG, atau WebP.']);

        [$berkas, $nama] = $this->simpanSementara((array) $request->file('berkas', []));

        try {
            $hasil = $this->runner->run(app(DaftarSpmb::class), Actor::publik(), [
                ...$request->only(['spmb_gelombang_id', 'spmb_jalur_id', 'tipe_asrama', 'nama', 'jk', 'tempat_lahir', 'tanggal_lahir', 'nisn', 'nik',
                    'asal_sekolah', 'alamat', 'wali_nama', 'wali_hubungan', 'wali_phone', 'wali_email', 'catatan_pendaftar', 'setuju']),
                'berkas' => $berkas, 'nama_berkas' => $nama, 'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
            ]);
        } catch (Throwable $e) {
            Storage::disk('local')->delete(array_values($berkas));
            throw $e;
        }

        if (! $hasil->isOk()) {
            Storage::disk('local')->delete(array_values($berkas));

            return back()->withInput()->withErrors(['nama' => (string) $hasil->message]);
        }

        $p = SpmbPendaftar::query()->findOrFail($hasil->data['id']);
        $request->session()->put('spmb.status_id', $p->id);

        return redirect()->to($p->urlBukti());
    }

    public function bukti(string $nomor): View
    {
        return view('publik.spmb.bukti', ['p' => $this->pendaftarNomor($nomor)]);
    }

    public function buktiPdf(string $nomor, DokumenLayanan $dokumen): Response
    {
        $p = $this->pendaftarNomor($nomor);

        return response($dokumen->buktiSpmb($p), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bukti-'.$p->nomor.'.pdf"',
        ]);
    }

    public function status(Request $request): View
    {
        $id = $request->session()->get('spmb.status_id');
        $p = $id !== null ? SpmbPendaftar::query()->with(['gelombang', 'jalur', 'dokumen'])->find($id) : null;

        return view('publik.spmb.status', ['p' => $p, 'dokumenLabel' => SpmbJalur::DOKUMEN]);
    }

    public function cekStatus(Request $request): RedirectResponse
    {
        $data = $request->validate(['nomor' => ['required', 'string', 'max:30'], 'tanggal_lahir' => ['required', 'date']],
            [], ['nomor' => 'nomor pendaftaran', 'tanggal_lahir' => 'tanggal lahir']);
        $p = SpmbPendaftar::query()->where('nomor', strtoupper(trim($data['nomor'])))->first();

        if ($p === null || ! $p->cocokTanggalLahir($data['tanggal_lahir'])) {
            return back()->withInput($request->only('nomor'))->withErrors(['nomor' => 'Nomor pendaftaran dan tanggal lahir tidak cocok.']);
        }

        $request->session()->put('spmb.status_id', $p->id);

        return redirect()->route('spmb.status');
    }

    public function unggahPerbaikan(Request $request): RedirectResponse
    {
        $p = SpmbPendaftar::query()->findOrFail((int) $request->session()->get('spmb.status_id'));
        $request->validate(['jenis' => ['required', 'string'], 'berkas' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120']],
            ['berkas.max' => 'Ukuran berkas maksimal 5 MB.', 'berkas.mimes' => 'Berkas harus PDF, JPG, PNG, atau WebP.']);

        [$berkas, $nama] = $this->simpanSementara(['x' => $request->file('berkas')]);

        try {
            $this->runner->run(app(UnggahDokumenSpmb::class), Actor::publik(), [
                'spmb_pendaftar_id' => $p->id, 'jenis' => $request->input('jenis'), 'path' => $berkas['x'], 'nama_asli' => $nama['x'],
                'tanggal_lahir' => $p->tanggal_lahir->toDateString(),
            ]);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($berkas['x']);
            throw $e;
        }

        return redirect()->route('spmb.status')->with('pesan', 'Berkas pengganti diterima. Panitia akan memeriksanya kembali.');
    }

    public function keluarStatus(Request $request): RedirectResponse
    {
        $request->session()->forget('spmb.status_id');

        return redirect()->route('spmb.status');
    }

    public function sandi(string $token): View
    {
        return view('publik.spmb.sandi', ['token' => $token, 'berlaku' => strlen($token) === 48 && TautanSandi::cari($token) !== null]);
    }

    public function aturSandi(Request $request, string $token): RedirectResponse
    {
        $this->runner->run(app(AturSandiDariTautan::class), Actor::publik(), [...$request->only(['password', 'password_confirmation']), 'token' => $token]);

        return redirect()->route('filament.admin.auth.login')->with('pesan', 'Sandi berhasil diatur. Silakan masuk.');
    }

    /** Unduh berkas pendaftar untuk panitia: URL bertanda tangan sementara + login + izin SPMB. */
    public function berkas(Request $request, SpmbDokumen $dokumen): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user !== null && ($user->can('spmb.verifikasi') || $user->can('spmb.view')), 403);
        abort_unless(AksesUnit::boleh(Actor::fromUser($user), $dokumen->pendaftar->unit_id), 403);

        return Storage::disk('local')->response($dokumen->path, $dokumen->label().' '.$dokumen->pendaftar->nomor.'.'.pathinfo($dokumen->path, PATHINFO_EXTENSION),
            ['Content-Type' => (string) $dokumen->mime, 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }

    private function pendaftarNomor(string $nomor): SpmbPendaftar
    {
        return SpmbPendaftar::query()->with(['gelombang.unit', 'jalur', 'dokumen'])->where('nomor', $nomor)->firstOrFail();
    }

    /**
     * Simpan unggahan ke `spmb/masuk/` (disk privat) dengan nama acak.
     *
     * @param  array<array-key, mixed>  $file
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function simpanSementara(array $file): array
    {
        $path = [];
        $nama = [];

        foreach ($file as $jenis => $f) {
            if ($f instanceof UploadedFile && $f->isValid()) {
                $path[(string) $jenis] = $f->storeAs('spmb/masuk', Str::random(40).'.'.strtolower($f->extension() ?: 'bin'), 'local');
                $nama[(string) $jenis] = $f->getClientOriginalName();
            }
        }

        return [array_filter($path), $nama];
    }
}

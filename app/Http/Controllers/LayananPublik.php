<?php

namespace App\Http\Controllers;

use App\Actions\Komunikasi\Alumni\IsiTracer;
use App\Actions\Komunikasi\Evoting\BeriSuara;
use App\Actions\Komunikasi\Evoting\BukaEvoting;
use App\Actions\Sarpras\LaporKerusakan;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\KegiatanAlumni;
use App\Enums\ModeLaporan;
use App\Enums\StatusLayanan;
use App\Models\Evoting;
use App\Models\EvotingPemilih;
use App\Models\Ruang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Halaman publik Fase 8 (SPEC §11): lapor kerusakan lewat QR ruang, tracer study alumni bertoken, dan bilik
 * e-voting berkode. Tanpa login; semua tulis lewat Action (aktor publik), throttle di rute, noindex + no-store.
 */
final class LayananPublik extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function laporForm(string $kode): Response
    {
        $ruang = self::ruang($kode);

        return $this->tampil('public.layanan.lapor', ['ruang' => $ruang, 'kode' => $kode, 'mode' => ModeLaporan::cases()], $ruang === null ? 404 : 200);
    }

    public function laporKirim(Request $request, string $kode): RedirectResponse
    {
        abort_if(self::ruang($kode) === null, 404);
        $request->validate(['foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']], ['foto.max' => 'Foto maksimal 5 MB.']);

        $input = array_filter($request->only(['mode', 'pelapor_nama', 'pelapor_kontak', 'judul', 'uraian']), fn (mixed $v): bool => $v !== null && $v !== '');
        $foto = $request->file('foto');

        if ($foto !== null) {
            $input['foto'] = $foto->storeAs('sarpras/kerusakan', Str::random(32).'.'.$foto->extension(), 'local');
        }

        $hasil = $this->runner->run(app(LaporKerusakan::class), Actor::publik(), [...$input, 'kode_lapor' => $kode]);

        return $hasil->isOk()
            ? redirect()->route('lapor.form', ['kode' => $kode])->with('nomor', $hasil->data['nomor'] ?? null)
            : redirect()->route('lapor.form', ['kode' => $kode])->withInput()->withErrors(['uraian' => (string) $hasil->message]);
    }

    public function tracerForm(string $token): Response
    {
        $alumni = strlen($token) === 40 ? IsiTracer::alumniDariToken($token) : null;

        return $this->tampil('public.layanan.tracer', [
            'alumni' => $alumni, 'token' => $token, 'kegiatan' => KegiatanAlumni::cases(), 'penghasilan' => IsiTracer::PENGHASILAN,
        ], $alumni === null && ! session()->has('selesai') ? 404 : 200);
    }

    public function tracerKirim(Request $request, string $token): RedirectResponse
    {
        $input = array_filter($request->only(['kegiatan', 'instansi', 'kota', 'relevansi', 'kepuasan', 'rentang_penghasilan', 'saran']), fn (mixed $v): bool => $v !== null && $v !== '');
        $hasil = $this->runner->run(app(IsiTracer::class), Actor::publik(), [
            ...$input, 'token' => $token, 'tampil_direktori' => $request->boolean('tampil_direktori'),
            'relevansi' => (int) ($input['relevansi'] ?? 0), 'kepuasan' => (int) ($input['kepuasan'] ?? 0),
        ]);

        return $hasil->isOk()
            ? redirect()->route('tracer.isi', ['token' => $token])->with('selesai', (string) $hasil->message)
            : redirect()->route('tracer.isi', ['token' => $token])->withInput()->withErrors(['kegiatan' => (string) $hasil->message]);
    }

    public function evoting(): Response
    {
        return $this->tampil('public.layanan.evoting', ['tahap' => 'kode']);
    }

    /** Kode dikirim lewat POST (tidak pernah di URL); surat suara ditampilkan bila kode cocok & belum memilih. */
    public function evotingCek(Request $request): Response|RedirectResponse
    {
        $kode = strtoupper(trim((string) $request->input('kode')));
        $pemilih = preg_match('/^[A-Z0-9]{6,12}$/', $kode) === 1
            ? EvotingPemilih::query()->where('kode_hash', BukaEvoting::hashKode($kode))->first() : null;
        $e = $pemilih !== null ? Evoting::query()->with(['kandidat' => fn ($q) => $q->orderBy('nomor_urut')])->find($pemilih->evoting_id) : null;

        if ($pemilih === null || $e === null) {
            return redirect()->route('evoting.publik')->withErrors(['kode' => 'Kode pemilih tidak dikenal. Periksa kembali kartu Anda.']);
        }

        if ($e->status !== StatusLayanan::Dibuka || ($e->selesai !== null && $e->selesai->isPast()) || ($e->mulai !== null && $e->mulai->isFuture())) {
            return redirect()->route('evoting.publik')->withErrors(['kode' => 'Pemilihan ini tidak sedang berlangsung.']);
        }

        if ($pemilih->sudah_memilih) {
            return redirect()->route('evoting.publik')->withErrors(['kode' => 'Kode ini sudah dipakai. Satu pemilih hanya satu suara.']);
        }

        return $this->tampil('public.layanan.evoting', ['tahap' => 'pilih', 'e' => $e, 'kode' => $kode]);
    }

    public function evotingPilih(Request $request): RedirectResponse
    {
        $request->validate(['evoting_id' => ['required', 'integer'], 'evoting_kandidat_id' => ['required', 'integer'], 'kode' => ['required', 'string', 'max:20']],
            ['evoting_kandidat_id.required' => 'Pilih salah satu kandidat.']);
        $hasil = $this->runner->run(app(BeriSuara::class), Actor::publik(), [...$request->only(['evoting_id', 'evoting_kandidat_id']), 'kode_pemilih' => $request->input('kode')]);

        return $hasil->isOk()
            ? redirect()->route('evoting.publik')->with('selesai', (string) $hasil->message)
            : redirect()->route('evoting.publik')->withErrors(['kode' => (string) $hasil->message]);
    }

    private static function ruang(string $kode): ?Ruang
    {
        return preg_match('/^[A-Za-z0-9]{6,16}$/', $kode) === 1
            ? Ruang::query()->withoutGlobalScopes()->where('kode_lapor', $kode)->first()
            : null;
    }

    /** @param  array<string, mixed>  $data */
    private function tampil(string $view, array $data, int $status = 200): Response
    {
        return response()->view($view, $data, $status)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }
}

<?php

namespace App\Http\Controllers\Perangkat;

use App\Actions\Absensi\AktifkanKiosk;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\JenisPerangkat;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutentikasiPerangkat;
use App\Models\PerangkatAbsen;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Mode Kiosk (SPEC §6.4): tablet di gerbang, layar penuh, tanpa login pengguna.
 * Diaktifkan sekali lewat tautan dari halaman Perangkat Absen; token disimpan di cookie httpOnly SameSite=Strict.
 */
final class LayarKiosk extends Controller
{
    /** Cookie kiosk berlaku ±5 tahun; dicabut dengan "Putar token" / nonaktifkan perangkat. */
    private const MENIT_COOKIE = 60 * 24 * 365 * 5;

    public function aktivasi(Request $request, string $kode): Response|View
    {
        $perangkat = PerangkatAbsen::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('kode_aktivasi_hash', PerangkatAbsen::hashToken($kode))->first();

        if ($perangkat === null) {
            return view('kiosk.pesan', ['judul' => 'Tautan tidak berlaku', 'pesan' => 'Tautan aktivasi tidak dikenal atau sudah dipakai. Minta tautan baru dari admin.']);
        }

        try {
            $hasil = app(ActionRunner::class)->run(app(AktifkanKiosk::class), Actor::perangkat($perangkat->id, $request->ip(), $request->userAgent()), ['kode' => $kode]);
        } catch (ValidationException $e) {
            return view('kiosk.pesan', ['judul' => 'Tautan tidak berlaku', 'pesan' => collect($e->errors())->flatten()->first()]);
        }

        $cookie = new Cookie(
            AutentikasiPerangkat::COOKIE,
            (string) $hasil->data['token'],
            now()->addMinutes(self::MENIT_COOKIE),
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            Cookie::SAMESITE_STRICT,
        );

        // Bukan redirect HTTP: tautan sering dibuka dari aplikasi chat (lintas situs), dan cookie SameSite=Strict
        // tidak ikut pada rantai redirect lintas situs. Halaman ini berpindah sendiri (navigasi satu situs).
        return response()->view('kiosk.pesan', [
            'judul' => 'Kiosk aktif',
            'pesan' => "Tablet ini sekarang menjadi {$perangkat->nama}. Membuka layar…",
            'lanjut' => route($perangkat->jenis->ruteLayar()),
        ])->withCookie($cookie);
    }

    public function tampil(Request $request): View
    {
        $token = $request->cookie(AutentikasiPerangkat::COOKIE);
        $perangkat = is_string($token) ? PerangkatAbsen::dariToken($token) : null;

        if ($perangkat === null || $perangkat->jenis !== JenisPerangkat::Kiosk) {
            return view('kiosk.pesan', [
                'judul' => 'Tablet belum diaktifkan',
                'pesan' => 'Buka tautan aktivasi dari menu Perangkat & Kartu → Perangkat Absen di tablet ini.',
            ]);
        }

        return view('kiosk.layar', [
            'perangkat' => $perangkat,
            'namaPondok' => (string) pengaturan('pondok.nama', config('app.name')),
            'urlFaceApi' => asset('js/nuqth/face-api/face-api.js'),
            'urlModel' => asset('js/nuqth/face-api/model'),
        ]);
    }
}

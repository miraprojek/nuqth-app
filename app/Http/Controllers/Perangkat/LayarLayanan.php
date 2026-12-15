<?php

namespace App\Http\Controllers\Perangkat;

use App\Actions\Komunikasi\BukuTamu\CatatTamu;
use App\Actions\Sarpras\Bel\ProsesBelTerjadwal;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\JenisPerangkat;
use App\Enums\StatusLayanan;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutentikasiPerangkat;
use App\Models\BelJadwal;
use App\Models\BelLog;
use App\Models\BelProfil;
use App\Models\Pengumuman;
use App\Models\PerangkatAbsen;
use App\Support\Waktu\Hijriah;
use App\Support\Waktu\JadwalSalat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Layar Bel digital & kiosk Buku Tamu (SPEC §6.13–6.14, Fase 8). Diaktifkan seperti kiosk gerbang (cookie
 * perangkat). Layar bel memanggil /layar-bel/status tiap 15 detik: endpoint itu menjalankan ProsesBelTerjadwal
 * (idempoten) lalu mengembalikan bel yang harus dibunyikan, riwayat, jadwal salat & ticker pengumuman.
 */
final class LayarLayanan extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function bel(Request $request): View
    {
        $perangkat = self::perangkatCookie($request, JenisPerangkat::LayarBel);

        if ($perangkat === null) {
            return view('kiosk.pesan', ['judul' => 'Layar bel belum diaktifkan', 'pesan' => 'Buka tautan aktivasi dari menu Perangkat Absen (jenis Layar Bel) di perangkat ini.']);
        }

        return view('kiosk.layar-bel', ['perangkat' => $perangkat, 'namaPondok' => (string) pengaturan('pondok.nama', config('app.name'))]);
    }

    public function status(Request $request): JsonResponse
    {
        /** @var PerangkatAbsen $perangkat */
        $perangkat = $request->attributes->get('perangkat');
        abort_unless($perangkat->jenis === JenisPerangkat::LayarBel, 403);

        $this->runner->run(app(ProsesBelTerjadwal::class), Actor::perangkat($perangkat->id, $request->ip(), $request->userAgent()), []);

        // Tanpa `sejak` = tarikan pertama layar (hanya riwayat). `sejak=0` sah: hari ini belum ada bel tercatat.
        $pertama = ! $request->query->has('sejak');
        $sejak = max(0, (int) $request->query('sejak', '0'));
        $q = BelLog::query()->whereDate('tanggal', today())
            ->where(fn ($w) => $w->whereNull('unit_id')->when($perangkat->unit_id !== null, fn ($x) => $x->orWhere('unit_id', $perangkat->unit_id)));
        $riwayat = (clone $q)->latest('id')->limit(6)->get();
        // Bel baru: hanya yang dibunyikan ≤ 2 menit lalu, agar layar yang baru menyala tidak memutar bel lama.
        $baru = ! $pertama ? (clone $q)->where('id', '>', $sejak)->where('dibunyikan_pada', '>=', now()->subMinutes(2))->orderBy('id')->get() : collect();

        return response()->json([
            'sekarang' => now()->toIso8601String(),
            'terakhir_id' => (int) ((clone $q)->max('id') ?? 0),
            'bunyi' => $baru->map(fn (BelLog $b): array => ['label' => $b->label, 'audio' => $b->audio_url, 'tts' => $b->teks_tts])->values(),
            'riwayat' => $riwayat->map(fn (BelLog $b): array => ['jam' => $b->dibunyikan_pada->format('H:i'), 'label' => $b->label, 'manual' => $b->jenis === 'manual'])->values(),
            'berikut' => self::belBerikut($perangkat->unit_id),
            'salat' => JadwalSalat::untuk(now()),
            'hijriah' => Hijriah::dari(now())['teks'],
            'ticker' => Pengumuman::query()->withoutGlobalScopes()->where('status', StatusLayanan::Tayang->value)->where('tampil_layar', true)
                ->where(fn ($w) => $w->whereNull('unit_id')->when($perangkat->unit_id !== null, fn ($x) => $x->orWhere('unit_id', $perangkat->unit_id)))
                ->latest('dikirim_pada')->limit(5)->pluck('judul')->values(),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function bukuTamu(Request $request): View
    {
        $perangkat = self::perangkatCookie($request, JenisPerangkat::BukuTamu);

        if ($perangkat === null) {
            return view('kiosk.pesan', ['judul' => 'Kiosk buku tamu belum diaktifkan', 'pesan' => 'Buka tautan aktivasi dari menu Perangkat Absen (jenis Buku Tamu) di tablet ini.']);
        }

        return view('kiosk.buku-tamu', ['perangkat' => $perangkat, 'namaPondok' => (string) pengaturan('pondok.nama', config('app.name'))]);
    }

    public function catatTamu(Request $request): JsonResponse
    {
        /** @var PerangkatAbsen $perangkat */
        $perangkat = $request->attributes->get('perangkat');
        abort_unless($perangkat->jenis === JenisPerangkat::BukuTamu, 403);
        $input = array_filter($request->only(['nama', 'instansi', 'phone', 'keperluan', 'bertemu', 'jumlah_orang']), fn (mixed $v): bool => $v !== null && $v !== '');

        try {
            $hasil = $this->runner->run(app(CatatTamu::class), Actor::perangkat($perangkat->id, $request->ip(), $request->userAgent()),
                [...$input, 'unit_id' => $perangkat->unit_id, 'jumlah_orang' => (int) ($input['jumlah_orang'] ?? 1)]);
        } catch (ValidationException $e) {
            return response()->json(['status' => 'rejected', 'message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['status' => $hasil->isOk() ? 'ok' : 'rejected', 'message' => $hasil->message], $hasil->isOk() ? 200 : 422);
    }

    private static function perangkatCookie(Request $request, JenisPerangkat $jenis): ?PerangkatAbsen
    {
        $token = $request->cookie(AutentikasiPerangkat::COOKIE);
        $perangkat = is_string($token) ? PerangkatAbsen::dariToken($token) : null;

        return $perangkat !== null && $perangkat->jenis === $jenis ? $perangkat : null;
    }

    /** @return array{jam: string, label: string}|null */
    private static function belBerikut(?int $unitId): ?array
    {
        $profil = BelProfil::query()->where('aktif', true)
            ->where(fn ($w) => $w->whereNull('unit_id')->when($unitId !== null, fn ($x) => $x->orWhere('unit_id', $unitId)))->pluck('id');
        $j = BelJadwal::query()->whereIn('bel_profil_id', $profil)->where('hari', now()->isoWeekday())->where('aktif', true)
            ->where('jam', '>', now()->format('H:i:s'))->orderBy('jam')->first();

        return $j === null ? null : ['jam' => substr((string) $j->jam, 0, 5), 'label' => $j->label];
    }
}

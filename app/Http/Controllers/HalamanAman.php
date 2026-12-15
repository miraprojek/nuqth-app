<?php

namespace App\Http\Controllers;

use App\Actions\Santri\Bsan\IsiSurveiRasaAman;
use App\Actions\Santri\Bsan\KirimLaporanPerundungan;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\JenisPerundungan;
use App\Enums\ModeLaporan;
use App\Models\Kelas;
use App\Models\LaporanPerundungan;
use App\Models\SurveiAman;
use App\Models\Unit;
use App\Support\Pembinaan\SurveiRasaAman;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Halaman publik Program Pondok Aman & Nyaman (BSAN, D-070): lapor perundungan (anonim/rahasia/biasa),
 * cek tanggapan via kode lacak, dan survei rasa aman anonim. Tanpa login; Actor publik; tidak menyimpan IP
 * atau identitas perangkat. Tulis lewat Action, dibatasi throttle.
 */
final class HalamanAman extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function lapor(): Response
    {
        return $this->tampil('public.bsan.lapor', [
            'unit' => Unit::query()->orderBy('kode')->pluck('nama', 'id')->all(),
            'jenis' => JenisPerundungan::cases(),
            'mode' => ModeLaporan::cases(),
        ]);
    }

    public function kirim(Request $request): RedirectResponse
    {
        $input = $request->only(['unit_id', 'mode', 'pelapor_nama', 'pelapor_kontak', 'jenis', 'lokasi', 'tanggal_kejadian', 'korban', 'terlapor', 'isi_laporan']);
        $hasil = $this->runner->run(app(KirimLaporanPerundungan::class), Actor::publik(), array_filter($input, fn (mixed $v): bool => $v !== null && $v !== ''));

        if (! $hasil->isOk()) {
            return redirect()->route('bsan.lapor')->withErrors(['isi_laporan' => (string) $hasil->message]);
        }

        return redirect()->route('bsan.lapor')->with('kode_lacak', $hasil->data['kode_lacak'] ?? null);
    }

    public function cek(Request $request): Response
    {
        $kode = strtoupper(trim((string) $request->query('kode', '')));
        $laporan = preg_match('/^AMN-[A-Z0-9]{8}$/', $kode) === 1
            ? LaporanPerundungan::query()->withoutGlobalScopes(['unit', 'kelas'])->where('kode_lacak', $kode)->first()
            : null;

        return $this->tampil('public.bsan.cek', ['kode' => $kode, 'laporan' => $laporan]);
    }

    public function survei(?string $kode = null): Response
    {
        $kode = strtoupper(trim((string) $kode));
        $survei = $kode === '' ? null : SurveiAman::query()->withoutGlobalScopes(['unit', 'kelas'])->where('kode', $kode)->first();
        $kelas = $survei === null ? [] : Kelas::query()->withoutGlobalScopes(['unit', 'kelas'])->whereNull('deleted_at')
            ->when($survei->unit_id !== null, fn ($q) => $q->where('unit_id', $survei->unit_id))
            ->whereHas('tahunAjaran', fn ($q) => $q->withoutGlobalScopes(['unit', 'kelas'])->where('is_aktif', true))
            ->orderBy('tingkat')->orderBy('nama')->pluck('nama', 'id')->all();

        return $this->tampil('public.bsan.survei', [
            'kode' => $kode,
            'survei' => $survei,
            'terbuka' => $survei?->terbuka() ?? false,
            'kelas' => $kelas,
            'butir' => SurveiRasaAman::BUTIR,
            'skala' => SurveiRasaAman::SKALA,
        ]);
    }

    public function isiSurvei(Request $request, string $kode): RedirectResponse
    {
        $input = ['kode' => $kode, ...$request->only(['kelas_id', 'jk']), 'jawaban' => array_map('intval', (array) $request->input('jawaban', []))];

        try {
            $hasil = $this->runner->run(app(IsiSurveiRasaAman::class), Actor::publik(), array_filter($input, fn (mixed $v): bool => $v !== null && $v !== ''));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('bsan.survei', ['kode' => $kode]));
        }

        if (! $hasil->isOk()) {
            return redirect()->route('bsan.survei', ['kode' => $kode])->withErrors(['kode' => (string) $hasil->message]);
        }

        return redirect()->route('bsan.survei', ['kode' => $kode])->with('terkirim', true);
    }

    /** @param  array<string, mixed>  $data */
    private function tampil(string $view, array $data): Response
    {
        return response(view($view, $data))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}

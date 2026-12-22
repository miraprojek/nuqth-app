<?php

namespace App\Http\Controllers;

use App\Actions\Ujian\CatatCetakUjian;
use App\Actions\Ujian\KirimNaskah;
use App\Actions\Ujian\SimpanBeritaAcara;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\UjianEvent;
use App\Models\UjianNaskah;
use App\Models\UjianRuangSesi;
use App\Models\User;
use App\Support\AksesUnit;
use App\Support\Dokumen\DokumenUjian;
use App\Support\Ujian\AksesNaskah;
use App\Support\Ujian\KalenderIcs;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pusat cetak event ujian tulis & lisan (Tahap 12C-2). Rute di panel admin; setiap unduhan tercatat lewat CatatCetakUjian.
 */
class UnduhUjian extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function ics(Request $request, UjianEvent $ujianEvent): Response
    {
        $this->catat($request, $ujianEvent, 'kalender', 'ics');

        return response(KalenderIcs::untuk($ujianEvent), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($ujianEvent->nama).'.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Pusat cetak (D-162): katalog DokumenUjian; rincian opsional kelas_id, tanggal, majelis_id, per_halaman. */
    public function cetak(Request $request, UjianEvent $ujianEvent, string $jenis, string $format): Response
    {
        abort_unless(isset(DokumenUjian::katalog($ujianEvent)[$jenis]), 404);
        $rincian = array_filter([
            'kelas_id' => $request->integer('kelas_id') ?: null, 'majelis_id' => $request->integer('majelis_id') ?: null,
            'per_halaman' => $request->integer('per_halaman') ?: null,
            'tanggal' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('tanggal')) ? (string) $request->query('tanggal') : null,
        ], fn (mixed $v): bool => $v !== null);
        $this->catat($request, $ujianEvent, $jenis, $format, $rincian);
        $dok = app(DokumenUjian::class)->buat($ujianEvent, $jenis, $format, $rincian);

        return response($dok['isi'], 200, [
            'Content-Type' => $dok['mime'],
            'Content-Disposition' => ($format === 'pdf' ? 'inline' : 'attachment').'; filename="'.$dok['nama'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Berkas naskah soal di disk privat: URL bertanda tangan berumur pendek + hak akses naskah + audit (D-153). */
    public function naskah(Request $request, UjianNaskah $naskah, int $versi): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(AksesNaskah::bolehUnduh(Actor::fromUser($user, Channel::Web), $naskah), 403);
        $berkas = ($naskah->berkas ?? [])[$versi - 1] ?? abort(404);
        abort_unless(Storage::disk(KirimNaskah::DISK)->exists($berkas['path']), 404);
        $ext = pathinfo($berkas['path'], PATHINFO_EXTENSION);
        $this->catat($request, $naskah->jadwal->event, 'naskah', $ext, ['naskah' => $naskah->id, 'versi' => $versi]);

        return Storage::disk(KirimNaskah::DISK)->download($berkas['path'], Str::slug($naskah->jadwal->mapel->nama.' tingkat '.$naskah->jadwal->tingkat)."-v{$versi}.{$ext}",
            ['Cache-Control' => 'private, no-store']);
    }

    /** Gambar tanda tangan berita acara (disk privat) untuk Command Center: URL bertanda tangan + akses event. */
    public function ttd(Request $request, UjianRuangSesi $ruangSesi): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('ujian_event.view') && $ruangSesi->ttd_path !== null, 404);
        abort_unless(AksesUnit::boleh(Actor::fromUser($user, Channel::Web), $ruangSesi->event->unit_id), 403);

        return Storage::disk(SimpanBeritaAcara::DISK)->response($ruangSesi->ttd_path, 'ttd.png', ['Cache-Control' => 'private, no-store']);
    }

    /** @param  array<string, scalar|null>  $rincian */
    private function catat(Request $request, UjianEvent $event, string $jenis, string $format = 'pdf', array $rincian = []): void
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $hasil = $this->runner->run(app(CatatCetakUjian::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()),
                array_filter(['ujian_event_id' => $event->id, 'jenis' => $jenis, 'format' => $format, 'rincian' => array_filter($rincian, fn (mixed $v): bool => $v !== null) ?: null]));
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak mengunduh dokumen ini.');
        } catch (ValidationException $e) {
            abort(422, implode(' ', $e->validator->errors()->all()));
        }

        abort_unless($hasil->isOk(), 403, (string) $hasil->message);
    }
}

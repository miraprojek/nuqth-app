<?php

namespace App\Http\Controllers;

use App\Actions\Surat\CatatEksporAgenda;
use App\Actions\Surat\CatatUnduhSurat;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\StatusCetak;
use App\Models\SuratCetak;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Support\Surat\DokumenSurat;
use App\Support\Surat\EksporAgenda;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Unduhan surat resmi, pindaian surat masuk, dan agenda (Tahap 12G-2), di dalam panel sehingga 2FA berlaku. Hak baca diperiksa Action auditnya. */
final class UnduhSurat extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function surat(Request $request, int $surat, DokumenSurat $dokumen): Response
    {
        $this->catat($request, 'surat', $surat);
        $s = SuratKeluar::query()->withoutGlobalScope('unit')->with('verifikasi')->findOrFail($surat);

        return UnduhIjazah::kirim($dokumen->pdf($s), 'application/pdf', DokumenSurat::nama($s));
    }

    public function cetak(Request $request, int $cetak): Response
    {
        $this->catat($request, 'cetak', $cetak);
        $c = SuratCetak::query()->findOrFail($cetak);
        abort_unless($c->status === StatusCetak::Selesai && $c->path !== null && Storage::disk('local')->exists($c->path), 404);

        return UnduhIjazah::kirim((string) Storage::disk('local')->get($c->path), 'application/pdf', "surat-gabungan-{$c->id}.pdf");
    }

    public function masuk(Request $request, int $surat): Response
    {
        $this->catat($request, 'masuk', $surat);
        $s = SuratMasuk::query()->withoutGlobalScope('unit')->findOrFail($surat);
        abort_unless($s->berkas !== null && Storage::disk('local')->exists($s->berkas), 404);
        $mime = (string) Storage::disk('local')->mimeType($s->berkas);

        return UnduhIjazah::kirim((string) Storage::disk('local')->get($s->berkas), $mime, "{$s->nomor_agenda}.".(['application/pdf' => 'pdf', 'image/png' => 'png'][$mime] ?? 'jpg'));
    }

    public function agenda(Request $request, string $arah): BinaryFileResponse
    {
        $actor = $this->jalankan($request, app(CatatEksporAgenda::class), ['arah' => $arah]);

        return response()->download(EksporAgenda::buat($arah, $actor), "agenda-surat-{$arah}.xlsx", ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
    }

    private function catat(Request $request, string $jenis, int $id): void
    {
        $this->jalankan($request, app(CatatUnduhSurat::class), ['jenis' => $jenis, 'id' => $id]);
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(Request $request, CatatUnduhSurat|CatatEksporAgenda $action, array $input): Actor
    {
        /** @var User $user */
        $user = $request->user();
        $actor = Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent());

        try {
            $this->runner->run($action, $actor, $input);
        } catch (AuthorizationException) {
            abort(403, 'Surat ini tidak bisa Anda buka.');
        }

        return $actor;
    }
}

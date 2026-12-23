<?php

namespace App\Http\Controllers;

use App\Actions\Kepribadian\CatatUnduhKepribadian;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\StatusCetak;
use App\Enums\StatusDokumenVerifikasi;
use App\Models\LaporanKepribadian;
use App\Models\LaporanKepribadianCetak;
use App\Models\User;
use App\Support\Dokumen\DokumenKepribadian;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Pratinjau draf dan unduhan Laporan Kepribadian di panel; hak diperiksa dan dicatat `CatatUnduhKepribadian`. Portal lewat `portal.dokumen`. */
final class UnduhKepribadian extends Controller
{
    public function __construct(private readonly ActionRunner $runner, private readonly DokumenKepribadian $dokumen) {}

    public function laporan(Request $request, int $laporan): Response
    {
        $this->catat($request, 'laporan', $laporan);
        $l = LaporanKepribadian::query()->withoutGlobalScope('unit')->with(['santri', 'verifikasi'])->findOrFail($laporan);
        abort_if($l->terbit() && $l->verifikasi?->status === StatusDokumenVerifikasi::Dicabut, 404);

        return UnduhIjazah::kirim($this->dokumen->laporan($l), 'application/pdf', 'laporan-kepribadian-'.Str::slug($l->santri->nama).'-'.$l->id.'.pdf');
    }

    public function massal(Request $request, int $cetak): Response
    {
        $this->catat($request, 'massal', $cetak);
        $c = LaporanKepribadianCetak::query()->withoutGlobalScope('unit')->findOrFail($cetak);
        $disk = Storage::disk('local');
        abort_unless($c->status === StatusCetak::Selesai && $c->path !== null && $disk->exists($c->path), 404);

        return UnduhIjazah::kirim((string) $disk->get($c->path), 'application/pdf', basename($c->path));
    }

    private function catat(Request $request, string $jenis, int $id): void
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $this->runner->run(app(CatatUnduhKepribadian::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), ['jenis' => $jenis, 'id' => $id]);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak membuka dokumen ini.');
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Actions\Ijazah\CatatUnduhIjazah;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\JenisIjazah;
use App\Enums\JenisKelamin;
use App\Enums\TipeRombel;
use App\Models\AlumniBerkas;
use App\Models\Ijazah;
use App\Models\IjazahPengajuan;
use App\Models\PengaturanIjazah;
use App\Models\Unit;
use App\Models\User;
use App\Queries\Ijazah\DataIjazah;
use App\Queries\Transkrip\DataTranskrip;
use App\Support\Dokumen\DokumenKelulusan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Unduhan ijazah & scan arsip dari panel (Tahap 12D-2). Semua tercatat di audit dan tidak pernah disimpan cache. */
final class UnduhIjazah extends Controller
{
    public function __construct(private readonly ActionRunner $runner, private readonly DokumenKelulusan $pdf, private readonly DataIjazah $data) {}

    public function cetak(Request $request, int $ijazah): Response
    {
        $i = Ijazah::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('jenis', JenisIjazah::Pondok->value)->findOrFail($ijazah);
        $this->catat($request, 'ijazah', $i->id);

        return self::kirim($this->pdf->ijazah($i), 'application/pdf', 'ijazah-'.Str::slug(str_replace('/', '-', $i->serial_no)).'.pdf');
    }

    /** Pratinjau CONTOH dengan data rekaan, untuk memeriksa ornamen & redaksi (`?jk=P`). */
    public function contoh(Request $request, Unit $unit): Response
    {
        $this->catat($request, 'contoh', $unit->id);
        $p = PengaturanIjazah::untukUnit($unit->id);

        return self::kirim($this->pdf->pratinjauIjazah($this->data->contoh($unit, $p, JenisKelamin::tryFrom((string) $request->query('jk')) ?? JenisKelamin::L), $p), 'application/pdf', 'contoh-ijazah.pdf');
    }

    /** Pratinjau CONTOH dengan data santri yang diajukan, sebelum disetujui pimpinan. */
    public function pratinjau(Request $request, int $pengajuan): Response
    {
        $a = IjazahPengajuan::query()->withoutGlobalScopes()->whereNull('deleted_at')->with(['santri', 'unit'])->findOrFail($pengajuan);
        $this->catat($request, 'pengajuan', $a->id);
        $p = PengaturanIjazah::untukUnit($a->unit_id);
        $lulus = DataTranskrip::tanggalLulus($a->santri, $a->unit, TipeRombel::PondokTmi) ?? now();

        return self::kirim($this->pdf->pratinjauIjazah($this->data->untuk($a->santri, $a->unit, $p, $a->data_arab ?? [], $lulus, now()), $p, $a->santri), 'application/pdf', 'pratinjau-ijazah.pdf');
    }

    public function berkas(Request $request, AlumniBerkas $berkas): Response
    {
        $this->catat($request, 'berkas', $berkas->id);

        return self::kirimBerkas($berkas);
    }

    public static function kirimBerkas(AlumniBerkas $b): Response
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($b->path), 404);
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$b->mime] ?? 'bin';

        return self::kirim((string) $disk->get($b->path), $b->mime, Str::slug($b->judul).'.'.$ext);
    }

    public static function kirim(string $isi, string $mime, string $nama): Response
    {
        return response($isi, 200, [
            'Content-Type' => $mime, 'Content-Disposition' => 'inline; filename="'.$nama.'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function catat(Request $request, string $jenis, int $id): void
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $this->runner->run(app(CatatUnduhIjazah::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), ['jenis' => $jenis, 'id' => $id]);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak membuka dokumen ini.');
        }
    }
}

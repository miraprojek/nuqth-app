<?php

namespace App\Http\Controllers;

use App\Actions\Dokumen\CatatUnduhPembinaan;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\Santri;
use App\Models\SuratPanggilan;
use App\Models\User;
use App\Support\Dokumen\DokumenPembinaan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unduh dokumen pembinaan (Fase 5): Surat Panggilan Wali (PDF tersimpan saat terbit; draf dibuat langsung
 * bertanda DRAF) dan Raport Tahfidz. Setiap unduhan dicatat lewat CatatUnduhPembinaan (R1).
 */
class UnduhPembinaan extends Controller
{
    public function __construct(
        private readonly ActionRunner $runner,
        private readonly DokumenPembinaan $dokumen,
    ) {}

    public function suratPanggilan(Request $request, int $surat): Response
    {
        $s = SuratPanggilan::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail($surat);
        $this->catat($request, ['jenis' => CatatUnduhPembinaan::SURAT_PANGGILAN, 'surat_panggilan_id' => $s->id]);
        $disk = Storage::disk('local');
        $isi = $s->pdf_path !== null && $disk->exists($s->pdf_path) ? (string) $disk->get($s->pdf_path) : $this->dokumen->suratPanggilan($s);

        return response($isi, 200, $this->kepala('surat-panggilan-'.Str::slug(str_replace('/', '-', $s->nomor ?? 'draf-'.$s->id)).'.pdf'));
    }

    public function raportTahfidz(Request $request, int $santri): Response
    {
        $s = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail($santri);
        $this->catat($request, ['jenis' => CatatUnduhPembinaan::RAPORT_TAHFIDZ, 'santri_id' => $s->id]);

        return response($this->dokumen->raportTahfidz($s), 200, $this->kepala('raport-tahfidz-'.Str::slug($s->nama).'.pdf'));
    }

    /** @param  array<string, mixed>  $input */
    private function catat(Request $request, array $input): void
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $hasil = $this->runner->run(app(CatatUnduhPembinaan::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), $input);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak mengunduh dokumen ini.');
        } catch (ValidationException $e) {
            abort(422, implode(' ', $e->validator->errors()->all()));
        }

        abort_unless($hasil->isOk(), 403, (string) $hasil->message);
    }

    /** @return array<string, string> */
    private function kepala(string $nama): array
    {
        return [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nama.'"',
            'Cache-Control' => 'private, no-store',
        ];
    }
}

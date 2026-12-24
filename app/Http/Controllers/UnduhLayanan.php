<?php

namespace App\Http\Controllers;

use App\Actions\Dokumen\CatatUnduhLayanan;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\Evoting;
use App\Models\LaporanKerusakan;
use App\Models\PerpustakaanBuku;
use App\Models\Ruang;
use App\Models\SuratKeluar;
use App\Models\User;
use App\Support\Dokumen\DokumenLayanan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unduhan dokumen layanan Fase 8 (di dalam panel: 2FA & cakupan unit berlaku). Setiap unduhan dicatat lewat
 * CatatUnduhLayanan (R1). Berkas privat (buku digital, foto kerusakan) dilayani dari disk lokal, bukan publik.
 */
final class UnduhLayanan extends Controller
{
    public function __construct(
        private readonly ActionRunner $runner,
        private readonly DokumenLayanan $dokumen,
    ) {}

    public function suratKeluar(Request $request, int $surat): Response
    {
        $s = SuratKeluar::query()->withoutGlobalScopes(['unit'])->where('jenis_surat', 'umum')->findOrFail($surat);
        $this->catat($request, ['jenis' => CatatUnduhLayanan::SURAT_KELUAR, 'id' => $s->id]);

        return response($this->dokumen->suratKeluar($s), 200, $this->kepala('application/pdf', 'inline', 'surat-'.Str::slug($s->nomor ?? 'draf-'.$s->id).'.pdf'));
    }

    public function labelRuang(Request $request): Response
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->query('ruang', '')))));
        $ruang = Ruang::query()->whereNotNull('kode_lapor')->when($ids !== [], fn ($q) => $q->whereKey($ids))->orderBy('kode')->get();
        abort_if($ruang->isEmpty(), 404, 'Tidak ada ruang.');
        $this->catat($request, ['jenis' => CatatUnduhLayanan::LABEL_RUANG, 'ids' => $ruang->modelKeys()]);

        return response($this->dokumen->labelRuang($ruang), 200, $this->kepala('application/pdf', 'inline', 'label-qr-ruang.pdf'));
    }

    public function kartuPemilih(Request $request, int $evoting): Response
    {
        $e = Evoting::query()->findOrFail($evoting);
        $this->catat($request, ['jenis' => CatatUnduhLayanan::KARTU_PEMILIH, 'id' => $e->id]);

        return response($this->dokumen->kartuPemilih($e), 200, $this->kepala('application/pdf', 'inline', 'kartu-pemilih-'.$e->id.'.pdf'));
    }

    public function bukuDigital(Request $request, int $buku): Response
    {
        $b = PerpustakaanBuku::query()->findOrFail($buku);
        abort_unless($b->berkas_digital !== null && Storage::disk('local')->exists($b->berkas_digital), 404);
        $this->catat($request, ['jenis' => CatatUnduhLayanan::BUKU_DIGITAL, 'id' => $b->id]);

        return response((string) Storage::disk('local')->get($b->berkas_digital), 200, $this->kepala('application/pdf', 'inline', Str::slug($b->judul).'.pdf'));
    }

    public function fotoKerusakan(Request $request, int $laporan): Response
    {
        $l = LaporanKerusakan::query()->withoutGlobalScopes()->findOrFail($laporan);
        $disk = Storage::disk('local');
        abort_unless($l->foto !== null && $disk->exists($l->foto), 404);
        $this->catat($request, ['jenis' => CatatUnduhLayanan::FOTO_KERUSAKAN, 'id' => $l->id]);

        return response((string) $disk->get($l->foto), 200, $this->kepala((string) ($disk->mimeType($l->foto) ?: 'image/jpeg'), 'inline', basename($l->foto)));
    }

    /** @param  array<string, mixed>  $input */
    private function catat(Request $request, array $input): void
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $hasil = $this->runner->run(app(CatatUnduhLayanan::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), $input);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak mengunduh dokumen ini.');
        } catch (ValidationException $e) {
            abort(422, implode(' ', $e->validator->errors()->all()));
        }

        abort_unless($hasil->isOk(), 403, (string) $hasil->message);
    }

    /** @return array<string, string> */
    private function kepala(string $tipe, string $disposisi, string $nama): array
    {
        return ['Content-Type' => $tipe, 'Content-Disposition' => $disposisi.'; filename="'.$nama.'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
    }
}

<?php

namespace App\Http\Controllers;

use App\Actions\Dokumen\CatatUnduhKeuangan;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\BuktiTransfer;
use App\Models\Donasi;
use App\Models\GajiSlip;
use App\Models\Pembayaran;
use App\Models\User;
use App\Queries\Keuangan\FilterLaporan;
use App\Support\AksesUnit;
use App\Support\Keuangan\DokumenKeuangan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unduh dokumen keuangan (Fase 6): kwitansi PDF, laporan ISAK 35 (PDF/Excel), berkas bukti transfer.
 * Kwitansi & laporan dicatat lewat CatatUnduhKeuangan (R1) agar jejak aksesnya ada di audit.
 */
class UnduhKeuangan extends Controller
{
    public function __construct(
        private readonly ActionRunner $runner,
        private readonly DokumenKeuangan $dokumen,
    ) {}

    public function kwitansi(Request $request, int $pembayaran): Response
    {
        $p = Pembayaran::query()->withoutGlobalScopes(['unit'])->findOrFail($pembayaran);
        $this->catat($request, ['jenis' => CatatUnduhKeuangan::KWITANSI, 'pembayaran_id' => $p->id, 'format' => 'pdf']);

        return response($this->dokumen->kwitansi($p), 200, $this->kepala('application/pdf', 'inline', 'kwitansi-'.Str::slug($p->nomor).'.pdf'));
    }

    public function laporan(Request $request, string $jenis, string $format): Response
    {
        abort_unless(isset(DokumenKeuangan::LAPORAN[$jenis]) && in_array($format, ['pdf', 'xlsx'], true), 404);
        $valid = $request->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'dana' => ['nullable', 'in:tanpa_pembatasan,dengan_pembatasan'],
        ]);
        $filter = FilterLaporan::dari($valid);

        /** @var User $user */
        $user = $request->user();
        abort_if($filter->unitId !== null && ! AksesUnit::boleh(Actor::fromUser($user), $filter->unitId), 403, 'Unit di luar cakupan Anda.');

        $this->catat($request, ['jenis' => CatatUnduhKeuangan::LAPORAN, 'laporan' => $jenis, 'format' => $format, 'filter' => $filter->toArray()]);
        $nama = Str::slug(DokumenKeuangan::LAPORAN[$jenis]).'-'.str_replace('-', '', $filter->dari).'-'.str_replace('-', '', $filter->sampai);

        return $format === 'xlsx'
            ? response($this->dokumen->xlsx($jenis, $filter), 200, $this->kepala('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'attachment', $nama.'.xlsx'))
            : response($this->dokumen->pdf($jenis, $filter), 200, $this->kepala('application/pdf', 'inline', $nama.'.pdf'));
    }

    public function slipGaji(Request $request, int $slip): Response
    {
        $s = GajiSlip::query()->findOrFail($slip);
        $this->catat($request, ['jenis' => CatatUnduhKeuangan::SLIP_GAJI, 'gaji_slip_id' => $s->id, 'format' => 'pdf']);

        return response($this->dokumen->slipGaji($s), 200, $this->kepala('application/pdf', 'inline', 'slip-'.Str::slug($s->nomor).'.pdf'));
    }

    public function kwitansiDonasi(Request $request, int $donasi): Response
    {
        $d = Donasi::query()->withoutGlobalScopes()->findOrFail($donasi);
        $this->catat($request, ['jenis' => CatatUnduhKeuangan::KWITANSI_DONASI, 'donasi_id' => $d->id, 'format' => 'pdf']);

        return response($this->dokumen->kwitansiDonasi($d), 200, $this->kepala('application/pdf', 'inline', 'kwitansi-donasi-'.Str::slug($d->nomor).'.pdf'));
    }

    public function buktiTransfer(Request $request, int $bukti): Response
    {
        abort_unless($request->user()?->can('pembayaran.verifikasi') || $request->user()?->can('pembayaran.terima'), 403);
        $b = BuktiTransfer::query()->withoutGlobalScopes(['unit'])->findOrFail($bukti);
        /** @var User $user */
        $user = $request->user();
        abort_unless(AksesUnit::boleh(Actor::fromUser($user), $b->unit_id), 403);
        $disk = Storage::disk('local');
        abort_unless($b->berkas_path !== null && $disk->exists($b->berkas_path), 404);

        return response((string) $disk->get($b->berkas_path), 200, $this->kepala((string) $disk->mimeType($b->berkas_path), 'inline', basename($b->berkas_path)));
    }

    /** @param  array<string, mixed>  $input */
    private function catat(Request $request, array $input): void
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $hasil = $this->runner->run(app(CatatUnduhKeuangan::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), $input);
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
        return [
            'Content-Type' => $tipe,
            'Content-Disposition' => $disposisi.'; filename="'.$nama.'"',
            'Cache-Control' => 'private, no-store',
        ];
    }
}

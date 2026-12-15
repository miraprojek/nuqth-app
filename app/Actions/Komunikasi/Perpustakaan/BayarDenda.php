<?php

namespace App\Actions\Komunikasi\Perpustakaan;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\Sederhana;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\SumberJurnal;
use App\Models\Akun;
use App\Models\PerpustakaanPinjam;
use Illuminate\Validation\ValidationException;

/**
 * Terima pembayaran denda perpustakaan: dijurnal langsung D Kas / K Pendapatan lain-lain (double-entry, D-101).
 * R2: menyentuh keuangan. Input: perpustakaan_pinjam_id, akun_kas_id?
 */
final class BayarDenda extends Action
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terima denda perpustakaan';
    }

    public function permission(): string
    {
        return 'perpustakaan.sirkulasi';
    }

    public function feature(): string
    {
        return 'perpustakaan';
    }

    public function rules(array $input): array
    {
        return [
            'perpustakaan_pinjam_id' => ['required', 'integer', 'exists:perpustakaan_pinjam,id'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = PerpustakaanPinjam::query()->with('eksemplar.buku')->lockForUpdate()->findOrFail((int) $input['perpustakaan_pinjam_id']);

        if ($p->status_denda !== 'belum' || $p->denda <= 0) {
            return ActionResult::rejected('Tidak ada denda yang perlu dibayar.');
        }

        $peta = PetaAkun::muat();
        $kas = Akun::query()->findOrFail((int) ($input['akun_kas_id'] ?? $peta->id(PetaAkun::KAS_TUNAI)));

        if (! $kas->is_kas_bank) {
            throw ValidationException::withMessages(['akun_kas_id' => 'Pilih akun kas/bank.']);
        }

        $tanggal = today()->toDateString();
        $jurnal = $this->poster->posting(Sederhana::jurnal(SumberJurnal::Kas, $tanggal, $p->eksemplar?->buku?->unit_id,
            "Denda perpustakaan {$p->eksemplar?->barcode} ({$p->hari_terlambat} hari)", [[$kas->id, $p->denda]],
            [[$peta->id(PetaAkun::PENDAPATAN_LAIN), $p->denda]], 'perpustakaan_pinjam', $p->id));
        $p->forceFill(['status_denda' => 'lunas', 'jurnal_id' => $jurnal->id])->save();

        return ActionResult::ok(data: ['id' => $p->id, 'jurnal_id' => $jurnal->id], subject: $p, before: ['status_denda' => 'belum'],
            after: ['status_denda' => 'lunas', 'denda' => $p->denda, 'jurnal' => $jurnal->nomor], message: 'Denda Rp '.number_format($p->denda, 0, ',', '.').' diterima.');
    }
}

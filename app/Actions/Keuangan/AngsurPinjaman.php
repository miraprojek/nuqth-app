<?php

namespace App\Actions\Keuangan;

use App\Accounting\PinjamanLayanan;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Models\PinjamanPegawai;
use Illuminate\Support\Carbon;

/**
 * Terima angsuran pinjaman pegawai secara tunai/transfer (di luar potongan gaji). R2.
 *
 * Input: pinjaman_pegawai_id, jumlah, akun_kas_id?, tanggal?
 */
final class AngsurPinjaman extends Action
{
    use CakupanUnit;

    public function __construct(private readonly PinjamanLayanan $layanan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terima angsuran pinjaman';
    }

    public function permission(): string
    {
        return 'gaji.pinjaman';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, PinjamanPegawai::class, self::id($input, 'pinjaman_pegawai_id'));
    }

    public function rules(array $input): array
    {
        return [
            'pinjaman_pegawai_id' => ['required', 'integer', 'exists:pinjaman_pegawai,id'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = PinjamanPegawai::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail((int) $input['pinjaman_pegawai_id']);
        $sebelum = $p->terbayar;
        $a = $this->layanan->angsurTunai($p, (string) ($input['tanggal'] ?? Carbon::today()->toDateString()), (int) $input['jumlah'],
            TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Tunai));

        return ActionResult::ok(data: ['id' => $a->id, 'sisa' => $p->sisa()], subject: $a, before: ['terbayar' => $sebelum],
            after: ['terbayar' => $p->terbayar, 'status' => $p->status->value], message: 'Angsuran '.Rupiah::format($a->jumlah)." {$p->nomor} diterima.");
    }
}

<?php

namespace App\Actions\Keuangan;

use App\Accounting\Rupiah;
use App\Accounting\UtangUsaha;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Models\Utang;
use Illuminate\Support\Carbon;

/**
 * Bayar utang vendor (sebagian/lunas). Utang ber-PPh 23 dipotong 2% → Utang Pajak + bukti potong. R2.
 *
 * Input: utang_id, jumlah, akun_kas_id?, tanggal?
 */
final class BayarUtang extends Action
{
    use CakupanUnit;

    public function __construct(private readonly UtangUsaha $layanan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Bayar utang vendor';
    }

    public function permission(): string
    {
        return 'utang.bayar';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Utang::class, self::id($input, 'utang_id'));
    }

    public function rules(array $input): array
    {
        return [
            'utang_id' => ['required', 'integer', 'exists:utang,id'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $u = Utang::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail((int) $input['utang_id']);
        $sebelum = $u->terbayar;
        $b = $this->layanan->bayar($u, (string) ($input['tanggal'] ?? Carbon::today()->toDateString()), (int) $input['jumlah'],
            TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Transfer));

        return ActionResult::ok(data: ['id' => $b->id, 'nomor' => $b->nomor, 'pph23' => $b->pph23, 'sisa' => $u->sisa()], subject: $b,
            before: ['terbayar' => $sebelum], after: ['terbayar' => $u->terbayar, 'status' => $u->status->value, 'pph23' => $b->pph23],
            message: "Pembayaran {$b->nomor} ".Rupiah::format($b->jumlah).($b->pph23 > 0 ? ' (PPh 23 dipotong '.Rupiah::format($b->pph23).')' : '').'.');
    }
}

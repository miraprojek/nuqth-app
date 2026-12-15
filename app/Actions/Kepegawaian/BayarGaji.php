<?php

namespace App\Actions\Kepegawaian;

use App\Accounting\Penggajian;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Models\GajiPeriode;
use Illuminate\Support\Carbon;

/**
 * Bayar neto gaji yang sudah diposting (D Utang gaji / K Kas-Bank). R2.
 *
 * Input: id, akun_kas_id?, tanggal?
 */
final class BayarGaji extends Action
{
    use CakupanUnit;

    public function __construct(private readonly Penggajian $gaji) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Bayar gaji';
    }

    public function permission(): string
    {
        return 'gaji.posting';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, GajiPeriode::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:gaji_periode,id'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = GajiPeriode::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail((int) $input['id']);
        $this->gaji->bayar($p, (string) ($input['tanggal'] ?? Carbon::today()->toDateString()), TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Transfer));

        return ActionResult::ok(data: ['id' => $p->id, 'jurnal_bayar_id' => $p->jurnal_bayar_id], subject: $p, before: ['status' => 'diposting'],
            after: ['status' => $p->status->value, 'akun_kas_id' => $p->akun_kas_id], message: "Gaji {$p->nomor} dibayar ".Rupiah::format($p->total_neto).'.');
    }
}

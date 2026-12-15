<?php

namespace App\Actions\Keuangan;

use App\Accounting\Rupiah;
use App\Accounting\Titipan;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Models\Santri;
use Illuminate\Support\Carbon;

/**
 * Kembalikan saldo titipan santri ke wali (tunai/transfer). Jurnal: D Titipan Santri / K Kas-Bank. R2.
 *
 * Input: santri_id, jumlah, akun_kas_id?, tanggal?, keterangan
 */
final class KembalikanTitipan extends Action
{
    use CakupanUnit;

    public function __construct(private readonly Titipan $titipan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Kembalikan saldo titipan';
    }

    public function permission(): string
    {
        return 'pembayaran.terima';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'keterangan' => ['required', 'string', 'min:3', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $sebelum = Titipan::saldo($santri->id);
        $mutasi = $this->titipan->kembalikan($santri, (string) ($input['tanggal'] ?? Carbon::today()->toDateString()), (int) $input['jumlah'],
            TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Tunai), trim((string) $input['keterangan']));

        return ActionResult::ok(
            data: ['id' => $mutasi->id, 'saldo_titipan' => Titipan::saldo($santri->id)],
            subject: $mutasi,
            before: ['saldo_titipan' => $sebelum],
            after: ['saldo_titipan' => Titipan::saldo($santri->id), 'dikembalikan' => (int) $input['jumlah']],
            message: 'Titipan '.Rupiah::format((int) $input['jumlah'])." dikembalikan kepada wali {$santri->nama}.",
        );
    }
}

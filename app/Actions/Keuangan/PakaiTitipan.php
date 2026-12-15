<?php

namespace App\Actions\Keuangan;

use App\Accounting\Rupiah;
use App\Accounting\Titipan;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use Illuminate\Support\Carbon;

/**
 * Alokasikan saldo titipan (lebih bayar) santri ke tagihan terbuka, FIFO jatuh tempo (D-082). Jurnal:
 * D Titipan Santri / K Piutang. R2.
 *
 * Input: santri_id, jumlah? (kosong = sebanyak mungkin), tanggal?
 */
final class PakaiTitipan extends Action
{
    use CakupanUnit;

    public function __construct(private readonly Titipan $titipan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Pakai saldo titipan untuk tagihan';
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
            'jumlah' => ['nullable', 'integer', 'min:1'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $sebelum = Titipan::saldo($santri->id);
        $pembayaran = $this->titipan->pakai($santri, (string) ($input['tanggal'] ?? Carbon::today()->toDateString()),
            isset($input['jumlah']) ? (int) $input['jumlah'] : null);

        return ActionResult::ok(
            data: ['pembayaran_id' => $pembayaran->id, 'nomor' => $pembayaran->nomor, 'saldo_titipan' => Titipan::saldo($santri->id)],
            subject: $pembayaran,
            before: ['saldo_titipan' => $sebelum],
            after: ['saldo_titipan' => Titipan::saldo($santri->id), 'nomor' => $pembayaran->nomor, 'jumlah' => $pembayaran->jumlah],
            message: 'Saldo titipan '.Rupiah::format($pembayaran->jumlah)." dialokasikan ({$pembayaran->nomor}).",
        );
    }
}

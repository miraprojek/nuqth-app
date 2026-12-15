<?php

namespace App\Actions\Keuangan;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\SetoranPajak;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Enums\StatusDokumen;
use App\Models\BuktiPotong;
use App\Models\PajakSetor;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Setor PPh 21/23 satu masa pajak: menjumlah bukti potong terutang, jurnal D Utang Pajak / K Kas, tandai disetor
 * (Pusat Pajak, D-089). R2.
 *
 * Input: jenis (pph21|pph23), tahun, bulan, tanggal?, ntpn?, akun_kas_id?
 */
final class SetorPajak extends Action
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Setor pajak';
    }

    public function permission(): string
    {
        return 'pajak.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in(['pph21', 'pph23'])],
            'tahun' => ['required', 'integer', 'between:2020,2100'],
            'bulan' => ['required', 'integer', 'between:1,12'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'ntpn' => ['nullable', 'string', 'max:40'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bp = BuktiPotong::query()->where('jenis', $input['jenis'])->where('tahun', $input['tahun'])->where('bulan', $input['bulan'])
            ->where('status', StatusDokumen::Terutang->value)->lockForUpdate()->get();
        $jumlah = (int) $bp->sum('pph');

        if ($jumlah <= 0) {
            return ActionResult::rejected('Tidak ada pajak terutang pada masa ini.');
        }

        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $label = $input['jenis'] === 'pph21' ? 'PPh 21' : 'PPh 23';
        $s = PajakSetor::query()->create([
            'nomor' => Penomoran::berikut('pajak_setor', 'SSP-'.Carbon::parse($tanggal)->format('Ym').'-'),
            'jenis' => $input['jenis'], 'tahun' => $input['tahun'], 'bulan' => $input['bulan'], 'tanggal' => $tanggal, 'jumlah' => $jumlah,
            'ntpn' => $input['ntpn'] ?? null, 'akun_kas_id' => TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Transfer),
        ]);
        $jurnal = $this->poster->posting(SetoranPajak::entri(PetaAkun::muat(), $tanggal, $s->akun_kas_id, $jumlah,
            sprintf('Setor %s masa %02d/%04d (%s)', $label, $input['bulan'], $input['tahun'], $s->nomor), $s->id));
        $s->forceFill(['jurnal_id' => $jurnal->id])->save();
        BuktiPotong::query()->whereIn('id', $bp->pluck('id'))->update(['status' => StatusDokumen::Disetor->value, 'pajak_setor_id' => $s->id]);

        return ActionResult::ok(data: ['id' => $s->id, 'nomor' => $s->nomor, 'jumlah' => $jumlah, 'bukti_potong' => $bp->count()], subject: $s, before: [],
            after: ['nomor' => $s->nomor, 'jenis' => $s->jenis, 'jumlah' => $jumlah, 'ntpn' => $s->ntpn], message: "Setoran {$label} ".Rupiah::format($jumlah).' dicatat.');
    }
}

<?php

namespace App\Actions\Kepegawaian;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\Penggajian;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusDokumen;
use App\Models\GajiPeriode;
use Illuminate\Support\Carbon;

/**
 * Posting draf gaji ke buku besar (D Beban gaji / K Utang gaji & potongan). Total bruto ≥ ambang transaksi besar
 * → menunggu persetujuan pejabat lain (D-087). R2.
 *
 * Input: id, tanggal?
 */
final class PostingGaji extends Action
{
    use CakupanUnit;

    public function __construct(private readonly Penggajian $gaji) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Posting gaji';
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
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = GajiPeriode::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail((int) $input['id']);

        if ($p->status !== StatusDokumen::Draf) {
            return ActionResult::rejected("Penggajian {$p->nomor} berstatus {$p->status->getLabel()}.");
        }

        if (AntreanPersetujuan::perluPersetujuan($p->total_bruto)) {
            $p->forceFill(['status' => StatusDokumen::MenungguPersetujuan])->save();
            $persetujuan = AntreanPersetujuan::ajukan(JenisPersetujuan::TransaksiBesar, 'gaji_periode', $p->id, "Gaji {$p->nomor} ({$p->jumlah_pegawai} pegawai)", $p->total_bruto,
                ['Beban gaji & honor '.Rupiah::format($p->total_bruto).'.', 'Utang gaji (neto) '.Rupiah::format($p->total_neto).'.', 'Cicilan pinjaman & PPh 21 dicatat saat disetujui.'], null);

            return ActionResult::ok(data: ['id' => $p->id, 'status' => $p->status->value, 'persetujuan_id' => $persetujuan->id], subject: $p,
                before: ['status' => 'draf'], after: ['status' => $p->status->value],
                warnings: ['Total ≥ '.Rupiah::format(AntreanPersetujuan::ambang()).': menunggu persetujuan '.istilah('mudir').'.'],
                message: "Gaji {$p->nomor} diajukan untuk persetujuan.");
        }

        $this->gaji->posting($p, (string) ($input['tanggal'] ?? Carbon::today()->toDateString()));

        return ActionResult::ok(data: ['id' => $p->id, 'status' => $p->status->value, 'jurnal_id' => $p->jurnal_id], subject: $p,
            before: ['status' => 'draf'], after: ['status' => $p->status->value, 'jurnal_id' => $p->jurnal_id], message: "Gaji {$p->nomor} diposting.");
    }
}

<?php

namespace App\Actions\Keuangan;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\Rupiah;
use App\Accounting\UtangUsaha;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Dana;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusDokumen;
use App\Models\Utang;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Catat utang ke vendor (D beban/aset/persediaan / K Utang Usaha) — D-085. Nominal ≥ ambang → persetujuan. R2.
 *
 * Input: vendor_id, unit_id?, tanggal, jatuh_tempo, no_faktur?, keterangan, akun_debit_id, dana?, jumlah, kena_pph23?
 */
final class CatatUtang extends Action
{
    use CakupanUnit;

    public function __construct(private readonly UtangUsaha $layanan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Catat utang vendor';
    }

    public function permission(): string
    {
        return 'utang.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'vendor_id' => ['required', 'integer', 'exists:vendor,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'jatuh_tempo' => ['required', 'date_format:Y-m-d', 'after_or_equal:tanggal'],
            'no_faktur' => ['nullable', 'string', 'max:60'],
            'keterangan' => ['required', 'string', 'min:3', 'max:255'],
            'akun_debit_id' => ['required', 'integer', Rule::exists('akun', 'id')->where('is_header', false)->where('is_aktif', true)->where('is_kas_bank', false)],
            'dana' => ['nullable', Rule::enum(Dana::class)],
            'jumlah' => ['required', 'integer', 'min:1'],
            'kena_pph23' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jumlah = (int) $input['jumlah'];
        $perlu = AntreanPersetujuan::perluPersetujuan($jumlah);
        $u = Utang::query()->create([
            'nomor' => Penomoran::berikut('utang', 'UT-'.Carbon::parse((string) $input['tanggal'])->format('Ym').'-'),
            'vendor_id' => $input['vendor_id'], 'unit_id' => $input['unit_id'] ?? null, 'tanggal' => $input['tanggal'], 'jatuh_tempo' => $input['jatuh_tempo'],
            'no_faktur' => $input['no_faktur'] ?? null, 'keterangan' => trim((string) $input['keterangan']), 'akun_debit_id' => $input['akun_debit_id'],
            'dana' => Dana::tryFrom((string) ($input['dana'] ?? '')) ?? Dana::TanpaPembatasan, 'jumlah' => $jumlah,
            'kena_pph23' => (bool) ($input['kena_pph23'] ?? false), 'status' => StatusDokumen::MenungguPersetujuan,
        ]);

        if ($perlu) {
            $p = AntreanPersetujuan::ajukan(JenisPersetujuan::TransaksiBesar, 'utang', $u->id, "Utang {$u->nomor} — {$u->keterangan}", $jumlah,
                ['Utang usaha bertambah '.Rupiah::format($jumlah).'.', 'Jurnal baru diposting setelah disetujui.'], null);

            return ActionResult::ok(data: ['id' => $u->id, 'nomor' => $u->nomor, 'status' => $u->status->value, 'persetujuan_id' => $p->id], subject: $u, before: [],
                after: ['nomor' => $u->nomor, 'jumlah' => $jumlah, 'status' => $u->status->value],
                warnings: ['Nominal ≥ '.Rupiah::format(AntreanPersetujuan::ambang()).': menunggu persetujuan '.istilah('mudir').'.'], message: "Utang {$u->nomor} diajukan untuk persetujuan.");
        }

        $this->layanan->posting($u);

        return ActionResult::ok(data: ['id' => $u->id, 'nomor' => $u->nomor, 'status' => $u->status->value], subject: $u, before: [],
            after: ['nomor' => $u->nomor, 'jumlah' => $jumlah, 'status' => $u->status->value], message: "Utang {$u->nomor} ".Rupiah::format($jumlah).' dicatat.');
    }
}

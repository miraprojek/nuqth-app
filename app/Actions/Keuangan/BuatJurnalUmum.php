<?php

namespace App\Actions\Keuangan;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\JurnalPoster;
use App\Accounting\PostingRules\JurnalUmum;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Dana;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusTransaksi;
use App\Models\JurnalDraf;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Jurnal umum (penyesuaian, penyusutan, reklasifikasi) (SPEC §6.11). Wajib seimbang per dana.
 * Total ≥ ambang transaksi besar disimpan sebagai draf dan diposting setelah disetujui Mudir. R2.
 *
 * Input: tanggal, unit_id?, keterangan, baris[{akun_id, debit?, kredit?, dana?, keterangan?}]
 */
final class BuatJurnalUmum extends Action
{
    use CakupanUnit;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Buat jurnal umum';
    }

    public function permission(): string
    {
        return 'keuangan.jurnal';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && (($input['unit_id'] ?? null) === null || $this->bolehUnitInput($actor, $input));
    }

    public function rules(array $input): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'keterangan' => ['required', 'string', 'min:3', 'max:255'],
            'baris' => ['required', 'array', 'min:2', 'max:100'],
            'baris.*.akun_id' => ['required', 'integer', 'exists:akun,id'],
            'baris.*.debit' => ['nullable', 'integer', 'min:0'],
            'baris.*.kredit' => ['nullable', 'integer', 'min:0'],
            'baris.*.dana' => ['nullable', Rule::enum(Dana::class)],
            'baris.*.keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unitId = isset($input['unit_id']) ? (int) $input['unit_id'] : null;
        /** @var list<array{akun_id: int, debit?: int|null, kredit?: int|null, dana?: string|null, keterangan?: string|null}> $baris */
        $baris = array_values((array) $input['baris']);
        $draft = JurnalUmum::entri((string) $input['tanggal'], $unitId, trim((string) $input['keterangan']), $baris);

        if ($draft->galat() !== []) {
            throw ValidationException::withMessages(['baris' => $draft->galat()]);
        }

        if (! $this->poster->periodeTerbuka($draft->tanggal)) {
            throw ValidationException::withMessages(['tanggal' => 'Periode tanggal tersebut sudah ditutup.']);
        }

        $total = $draft->totalDebit();

        if (AntreanPersetujuan::perluPersetujuan($total)) {
            $draf = JurnalDraf::query()->create([
                'unit_id' => $unitId, 'tanggal' => $draft->tanggal, 'keterangan' => $draft->keterangan,
                'baris' => $baris, 'total' => $total, 'status' => StatusTransaksi::MenungguPersetujuan,
            ]);

            $persetujuan = AntreanPersetujuan::ajukan(
                JenisPersetujuan::TransaksiBesar, 'jurnal_draf', $draf->id, "Jurnal umum — {$draf->keterangan}", $total,
                ['Jurnal umum '.count($baris).' baris, total '.Rupiah::format($total).'.', 'Jurnal baru diposting setelah disetujui.'],
                null,
            );

            return ActionResult::ok(
                data: ['draf_id' => $draf->id, 'persetujuan_id' => $persetujuan->id, 'status' => StatusTransaksi::MenungguPersetujuan->value],
                subject: $draf,
                before: [],
                after: ['keterangan' => $draf->keterangan, 'total' => $total, 'status' => StatusTransaksi::MenungguPersetujuan->value],
                warnings: ['Total ≥ '.Rupiah::format(AntreanPersetujuan::ambang()).': menunggu persetujuan '.istilah('mudir').'.'],
                message: 'Jurnal umum diajukan untuk persetujuan.',
            );
        }

        $jurnal = $this->poster->posting($draft);

        return ActionResult::ok(
            data: ['jurnal_id' => $jurnal->id, 'nomor' => $jurnal->nomor, 'total' => $total],
            subject: $jurnal,
            before: [],
            after: ['nomor' => $jurnal->nomor, 'tanggal' => $draft->tanggal, 'total' => $total],
            message: "Jurnal {$jurnal->nomor} ".Rupiah::format($total).' diposting.',
        );
    }
}

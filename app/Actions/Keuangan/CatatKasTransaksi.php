<?php

namespace App\Actions\Keuangan;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\DraftJurnal;
use App\Accounting\JurnalPoster;
use App\Accounting\PostingRules\TransaksiKas;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Dana;
use App\Enums\JenisKas;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusTransaksi;
use App\Models\Akun;
use App\Models\KasTransaksi;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Kas masuk/keluar dan mutasi (setor/tarik bank, pindah kas) (SPEC §6.11). Nominal ≥ ambang transaksi besar
 * tidak langsung diposting: masuk antrean persetujuan Mudir dan baru dijurnal setelah disetujui. R2.
 *
 * Input: jenis, tanggal?, unit_id?, akun_kas_id, akun_lawan_id, jumlah, dana?, keterangan, no_bukti?, vendor_id?
 */
final class CatatKasTransaksi extends Action
{
    use CakupanUnit;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Catat transaksi kas & bank';
    }

    public function permission(): string
    {
        return 'kas.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && (($input['unit_id'] ?? null) === null || $this->bolehUnitInput($actor, $input));
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::enum(JenisKas::class)],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'akun_kas_id' => ['required', 'integer', 'exists:akun,id'],
            'akun_lawan_id' => ['required', 'integer', 'exists:akun,id', 'different:akun_kas_id'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'dana' => ['nullable', Rule::enum(Dana::class)],
            'keterangan' => ['required', 'string', 'min:3', 'max:255'],
            'no_bukti' => ['nullable', 'string', 'max:60'],
            'vendor_id' => ['nullable', 'integer', 'exists:vendor,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = JenisKas::from((string) $input['jenis']);
        $kas = Akun::query()->findOrFail((int) $input['akun_kas_id']);
        $lawan = Akun::query()->findOrFail((int) $input['akun_lawan_id']);

        if (! $kas->is_kas_bank) {
            throw ValidationException::withMessages(['akun_kas_id' => 'Pilih akun kas/bank.']);
        }

        if ($jenis === JenisKas::Mutasi && ! $lawan->is_kas_bank) {
            throw ValidationException::withMessages(['akun_lawan_id' => 'Mutasi hanya antar akun kas/bank.']);
        }

        if ($jenis !== JenisKas::Mutasi && $lawan->is_kas_bank) {
            throw ValidationException::withMessages(['akun_lawan_id' => 'Perpindahan antar kas/bank dicatat sebagai mutasi.']);
        }

        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $jumlah = (int) $input['jumlah'];

        if (! $this->poster->periodeTerbuka($tanggal)) {
            throw ValidationException::withMessages(['tanggal' => 'Periode tanggal tersebut sudah ditutup.']);
        }

        $awalan = match ($jenis) {
            JenisKas::Masuk => 'BKM',
            JenisKas::Keluar => 'BKK',
            JenisKas::Mutasi => 'MTS',
        };

        $perluPersetujuan = AntreanPersetujuan::perluPersetujuan($jumlah);
        $trx = KasTransaksi::query()->create([
            'nomor' => Penomoran::berikut('kas_transaksi', $awalan.'-'.Carbon::parse($tanggal)->format('Ym').'-'),
            'unit_id' => $input['unit_id'] ?? null,
            'tanggal' => $tanggal,
            'jenis' => $jenis,
            'akun_kas_id' => $kas->id,
            'akun_lawan_id' => $lawan->id,
            'jumlah' => $jumlah,
            'dana' => Dana::tryFrom((string) ($input['dana'] ?? '')) ?? Dana::TanpaPembatasan,
            'keterangan' => trim((string) $input['keterangan']),
            'no_bukti' => $input['no_bukti'] ?? null,
            'vendor_id' => $input['vendor_id'] ?? null,
            'status' => $perluPersetujuan ? StatusTransaksi::MenungguPersetujuan : StatusTransaksi::Posted,
        ]);

        if ($perluPersetujuan) {
            $persetujuan = AntreanPersetujuan::ajukan(
                JenisPersetujuan::TransaksiBesar, 'kas_transaksi', $trx->id,
                "{$jenis->getLabel()} {$trx->nomor} — {$trx->keterangan}", $jumlah,
                [
                    "{$jenis->getLabel()} ".Rupiah::format($jumlah)." melalui {$kas->label()}.",
                    "Akun lawan: {$lawan->label()}.",
                    'Jurnal baru diposting setelah disetujui.',
                ],
                null,
            );

            return ActionResult::ok(
                data: ['id' => $trx->id, 'nomor' => $trx->nomor, 'status' => $trx->status->value, 'persetujuan_id' => $persetujuan->id],
                subject: $trx,
                before: [],
                after: ['nomor' => $trx->nomor, 'jumlah' => $jumlah, 'status' => $trx->status->value],
                warnings: ['Nominal ≥ '.Rupiah::format(AntreanPersetujuan::ambang()).': menunggu persetujuan '.istilah('mudir').'.'],
                message: "Transaksi {$trx->nomor} diajukan untuk persetujuan.",
            );
        }

        $jurnal = $this->poster->posting(self::draf($trx));
        $trx->forceFill(['jurnal_id' => $jurnal->id])->save();

        return ActionResult::ok(
            data: ['id' => $trx->id, 'nomor' => $trx->nomor, 'status' => $trx->status->value, 'jurnal' => $jurnal->nomor],
            subject: $trx,
            before: [],
            after: ['nomor' => $trx->nomor, 'jumlah' => $jumlah, 'status' => $trx->status->value, 'jurnal' => $jurnal->nomor],
            message: "Transaksi {$trx->nomor} ".Rupiah::format($jumlah).' diposting.',
        );
    }

    /** Draf jurnal transaksi kas (juga dipakai saat transaksi besar disetujui). */
    public static function draf(KasTransaksi $trx): DraftJurnal
    {
        return TransaksiKas::entri($trx->jenis, $trx->tanggal->toDateString(), $trx->unit_id, $trx->akun_kas_id, $trx->akun_lawan_id, $trx->jumlah, $trx->dana, "{$trx->nomor} — {$trx->keterangan}", $trx->id);
    }
}

<?php

namespace App\Actions\Keuangan;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\PinjamanLayanan;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPersetujuan;
use App\Enums\MetodeBayar;
use App\Enums\StatusDokumen;
use App\Models\Pegawai;
use App\Models\PinjamanPegawai;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;

/**
 * Cairkan pinjaman (kasbon) pegawai; cicilan dipotong otomatis dari gaji (D-085). ≥ ambang → persetujuan. R2.
 *
 * Input: pegawai_id, jumlah, tenor_bulan, akun_kas_id?, tanggal?, keterangan?
 */
final class CairkanPinjaman extends Action
{
    use CakupanUnit;

    public function __construct(private readonly PinjamanLayanan $layanan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Cairkan pinjaman pegawai';
    }

    public function permission(): string
    {
        return 'gaji.pinjaman';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Pegawai::class, self::id($input, 'pegawai_id'));
    }

    public function rules(array $input): array
    {
        return [
            'pegawai_id' => ['required', 'integer', 'exists:pegawai,id'],
            'jumlah' => ['required', 'integer', 'min:10000'],
            'tenor_bulan' => ['required', 'integer', 'between:1,60'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawai = Pegawai::query()->withoutGlobalScopes()->findOrFail((int) $input['pegawai_id']);
        $jumlah = (int) $input['jumlah'];
        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $p = PinjamanPegawai::query()->create([
            'nomor' => Penomoran::berikut('pinjaman_pegawai', 'PJ-'.Carbon::parse($tanggal)->format('Ym').'-'),
            'pegawai_id' => $pegawai->id, 'unit_id' => $pegawai->unit_id, 'tanggal' => $tanggal, 'jumlah' => $jumlah,
            'tenor_bulan' => (int) $input['tenor_bulan'], 'cicilan' => (int) ceil($jumlah / (int) $input['tenor_bulan']),
            'akun_kas_id' => TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Tunai),
            'keterangan' => $input['keterangan'] ?? null, 'status' => StatusDokumen::MenungguPersetujuan,
        ]);

        if (AntreanPersetujuan::perluPersetujuan($jumlah)) {
            $s = AntreanPersetujuan::ajukan(JenisPersetujuan::TransaksiBesar, 'pinjaman_pegawai', $p->id, "Pinjaman {$p->nomor} — {$pegawai->nama()}", $jumlah,
                ['Kas keluar '.Rupiah::format($jumlah).'.', 'Cicilan '.Rupiah::format($p->cicilan)." × {$p->tenor_bulan} bulan dipotong dari gaji."], null);

            return ActionResult::ok(data: ['id' => $p->id, 'status' => $p->status->value, 'persetujuan_id' => $s->id], subject: $p, before: [],
                after: ['nomor' => $p->nomor, 'jumlah' => $jumlah, 'status' => $p->status->value], message: "Pinjaman {$p->nomor} diajukan untuk persetujuan.");
        }

        $this->layanan->cairkan($p);

        return ActionResult::ok(data: ['id' => $p->id, 'nomor' => $p->nomor, 'cicilan' => $p->cicilan], subject: $p, before: [],
            after: ['nomor' => $p->nomor, 'jumlah' => $jumlah, 'cicilan' => $p->cicilan, 'status' => $p->status->value],
            message: "Pinjaman {$p->nomor} ".Rupiah::format($jumlah).' dicairkan.');
    }
}

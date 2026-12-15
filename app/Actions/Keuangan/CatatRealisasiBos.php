<?php

namespace App\Actions\Keuangan;

use App\Accounting\DanaBos;
use App\Accounting\JurnalPoster;
use App\Accounting\PostingRules\RealisasiBos;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Enums\StatusDokumen;
use App\Models\Anggaran;
use App\Models\AnggaranBaris;
use App\Models\BosRealisasi;
use App\Support\AksesUnit;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Catat belanja Dana BOS terhadap baris RKAS yang disahkan (⚙ bos, D-088). Tidak boleh melampaui pagu baris dan
 * batas honor. Jurnal: D Beban / K Kas BOS, dana dengan pembatasan. R2.
 *
 * Input: anggaran_baris_id, tanggal?, uraian, jumlah, akun_kas_id?, no_bukti?
 */
final class CatatRealisasiBos extends Action
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Catat realisasi Dana BOS';
    }

    public function permission(): string
    {
        return 'bos.kelola';
    }

    public function feature(): string
    {
        return 'bos';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $baris = AnggaranBaris::query()->find(self::id($input, 'anggaran_baris_id'));
        $unitId = $baris === null ? null : Anggaran::query()->withoutGlobalScopes()->whereKey($baris->anggaran_id)->value('unit_id');

        return $unitId === null || AksesUnit::boleh($actor, (int) $unitId);
    }

    public function rules(array $input): array
    {
        return [
            'anggaran_baris_id' => ['required', 'integer', 'exists:anggaran_baris,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'uraian' => ['required', 'string', 'min:3', 'max:255'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'no_bukti' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $baris = AnggaranBaris::query()->lockForUpdate()->findOrFail((int) $input['anggaran_baris_id']);
        $rkas = Anggaran::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($baris->anggaran_id);

        if ($rkas->jenis !== 'rkas_bos' || $rkas->status !== StatusDokumen::Disahkan) {
            return ActionResult::rejected('Realisasi BOS hanya untuk baris RKAS BOS yang sudah disahkan.');
        }

        $jumlah = (int) $input['jumlah'];
        $terpakai = (int) BosRealisasi::query()->withoutGlobalScopes()->where('anggaran_baris_id', $baris->id)->where('status', 'aktif')->sum('jumlah');

        if ($terpakai + $jumlah > $baris->jumlah) {
            throw ValidationException::withMessages(['jumlah' => 'Melebihi sisa anggaran baris ('.Rupiah::format($baris->jumlah - $terpakai).').']);
        }

        if ($baris->komponen_bos === 'honor' && DanaBos::realisasiHonor($rkas) + $jumlah > DanaBos::batasHonor($rkas)) {
            throw ValidationException::withMessages(['jumlah' => 'Belanja honor BOS melebihi batas '.DanaBos::persenHonor().'% pagu ('.Rupiah::format(DanaBos::batasHonor($rkas)).').']);
        }

        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $r = BosRealisasi::query()->create([
            'nomor' => Penomoran::berikut('bos_realisasi', 'BOS-'.Carbon::parse($tanggal)->format('Ym').'-'),
            'anggaran_baris_id' => $baris->id, 'unit_id' => $rkas->unit_id, 'tanggal' => $tanggal, 'uraian' => trim((string) $input['uraian']),
            'komponen_bos' => (string) $baris->komponen_bos, 'jumlah' => $jumlah,
            'akun_kas_id' => TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Transfer), 'no_bukti' => $input['no_bukti'] ?? null, 'status' => 'aktif',
        ]);
        $jurnal = $this->poster->posting(RealisasiBos::entri($tanggal, $rkas->unit_id, $baris->akun_id, $r->akun_kas_id, $jumlah, "Realisasi BOS {$r->nomor} — {$r->uraian}", $r->id));
        $r->forceFill(['jurnal_id' => $jurnal->id])->save();

        return ActionResult::ok(data: ['id' => $r->id, 'nomor' => $r->nomor, 'sisa_baris' => $baris->jumlah - $terpakai - $jumlah], subject: $r, before: [],
            after: ['nomor' => $r->nomor, 'komponen' => $r->komponen_bos, 'jumlah' => $jumlah], message: "Realisasi BOS {$r->nomor} ".Rupiah::format($jumlah).' dicatat.');
    }
}

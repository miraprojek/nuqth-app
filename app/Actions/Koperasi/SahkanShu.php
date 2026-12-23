<?php

namespace App\Actions\Koperasi;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\Koperasi;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\Akun;
use App\Models\KoperasiShu;
use App\Queries\Koperasi\HasilUsaha;
use App\Support\Koperasi\AlokasiShu;
use Illuminate\Support\Carbon;

/**
 * Sahkan atau kembalikan SHU; pengesah bukan penyusun (D-213). Angka dihitung ulang dari jurnal, dan jurnal penetapannya bertanggal hari ini karena tahun
 * bukunya terkunci. R3: tidak tersedia untuk AI agent.
 *
 * Input: id, setujui (bool), catatan? (wajib bila dikembalikan)
 */
final class SahkanShu extends Action
{
    use CakupanUnit;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Sahkan SHU koperasi';
    }

    public function permission(): string
    {
        return 'koperasi.shu_sahkan';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, KoperasiShu::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:koperasi_shu,id'],
            'setujui' => ['required', 'boolean'],
            'catatan' => ['nullable', 'required_if:setujui,false,0', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $shu = KoperasiShu::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($shu->status !== StatusKoperasi::Diajukan) {
            return ActionResult::rejected("SHU {$shu->nomor} tidak sedang menunggu pengesahan.");
        }

        if ($actor->userId === null || in_array($actor->userId, [$shu->created_by, $shu->disusun_oleh], true)) {
            return ActionResult::rejected('SHU harus disahkan orang lain, bukan penyusunnya.');
        }

        if (! $input['setujui']) {
            $shu->forceFill(['status' => StatusKoperasi::Draf, 'catatan' => $input['catatan']])->save();

            return ActionResult::ok(data: ['id' => $shu->id, 'status' => 'draf'], subject: $shu, before: ['status' => 'diajukan'], after: ['status' => 'draf', 'catatan' => $input['catatan']], message: "SHU {$shu->nomor} dikembalikan ke penyusun.");
        }

        if (($alasan = HasilUsaha::belumDitutup($shu->tahun)) !== null) {
            return ActionResult::rejected($alasan);
        }

        if (HasilUsaha::hitung("{$shu->tahun}-01-01", "{$shu->tahun}-12-31", $shu->unit_id)['hasil'] !== $shu->total) {
            return ActionResult::rejected('Jurnal tahun ini berubah sejak SHU disusun. Kembalikan ke penyusun supaya dihitung ulang.');
        }

        $jurnal = $this->poster->posting(Koperasi::shu(PetaAkun::muat(), Carbon::today()->toDateString(), $shu->unit_id, $shu->alokasi, $shu->sisa_pembulatan, "Penetapan SHU koperasi {$shu->nomor}", $shu->id));
        $shu->forceFill(['status' => StatusKoperasi::Disahkan, 'disahkan_oleh' => $actor->userId, 'disahkan_at' => now(), 'jurnal_id' => $jurnal->id])->save();
        $shu->load(['unit', 'penyusun', 'pengesah']);
        $akun = Akun::query()->whereIn('kode_sistem', array_column(AlokasiShu::POS, 'akun'))->pluck('kode', 'kode_sistem');
        $shu->forceFill(['data' => [
            'nomor' => $shu->nomor, 'tahun' => $shu->tahun, 'unit' => $shu->unit->nama, 'tanggal' => $jurnal->tanggal->toDateString(), 'komponen' => $shu->komponen, 'total' => $shu->total,
            'alokasi' => array_map(fn (string $k): array => ['nama' => AlokasiShu::POS[$k]['nama'], 'akun' => $akun[AlokasiShu::POS[$k]['akun']] ?? null, ...$shu->alokasi[$k]], array_keys(AlokasiShu::POS)),
            'sisa_pembulatan' => $shu->sisa_pembulatan, 'catatan' => $shu->catatan, 'jurnal' => $jurnal->nomor, 'penyusun' => $shu->penyusun?->name, 'pengesah' => $shu->pengesah?->name, 'disahkan_at' => now()->format('Y-m-d H:i:s'),
        ]])->save();

        return ActionResult::ok(data: ['id' => $shu->id, 'jurnal' => $jurnal->nomor], subject: $shu, before: ['status' => 'diajukan'], after: ['status' => 'disahkan', 'total' => $shu->total, 'alokasi' => $shu->alokasi, 'jurnal' => $jurnal->nomor],
            message: "SHU {$shu->nomor} disahkan sebesar ".Rupiah::format($shu->total).'.');
    }
}

<?php

namespace App\Actions\Reward;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\Koperasi;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumen;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiShu;
use App\Models\RewardPegawai;
use App\Models\RewardPegawaiItem;
use App\Support\Keuangan\SaldoPegawai;
use Illuminate\Support\Carbon;

/**
 * Setujui atau tolak reward; pemutus bukan pengaju dan bukan penerima (D-216). Disetujui = satu jurnal dan saldo tiap penerima bertambah. R2.
 *
 * Input: id, setujui (bool), catatan? (wajib bila ditolak)
 */
final class SetujuiReward extends Action
{
    use CakupanUnit;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Putuskan reward pegawai';
    }

    public function permission(): string
    {
        return 'reward.setujui';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, RewardPegawai::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:reward_pegawai,id'],
            'setujui' => ['required', 'boolean'],
            'catatan' => ['nullable', 'required_if:setujui,false,0', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        // Urutan kunci: SHU, reward, lalu pegawai; sama dengan pembatalan SHU.
        $shuId = RewardPegawai::query()->withoutGlobalScopes(['unit'])->whereKey((int) $input['id'])->value('koperasi_shu_id');
        $shu = $shuId === null ? null : KoperasiShu::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail($shuId);
        $r = RewardPegawai::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($r->status !== StatusDokumen::Menunggu) {
            return ActionResult::rejected("Reward {$r->nomor} tidak sedang menunggu persetujuan.");
        }

        if ($actor->userId === null || in_array($actor->userId, [$r->created_by, $r->diajukan_oleh], true)) {
            return ActionResult::rejected('Reward harus diputuskan orang lain, bukan pengajunya.');
        }

        $item = $r->item()->with('pegawai')->orderBy('pegawai_id')->get();

        if ($item->contains(fn (RewardPegawaiItem $i): bool => $i->pegawai->user_id === $actor->userId)) {
            return ActionResult::rejected('Anda termasuk penerima reward ini. Minta pejabat lain memutuskannya.');
        }

        $putusan = ['diputus_oleh' => $actor->userId, 'diputus_at' => now(), 'catatan_putusan' => $input['catatan'] ?? null];

        if (! $input['setujui']) {
            $r->forceFill([...$putusan, 'status' => StatusDokumen::Ditolak])->save();

            return ActionResult::ok(data: ['id' => $r->id, 'status' => 'ditolak'], subject: $r, before: ['status' => 'menunggu'], after: ['status' => 'ditolak', 'catatan' => $input['catatan']], message: "Reward {$r->nomor} ditolak.");
        }

        if ($shu !== null && ($shu->status !== StatusKoperasi::Disahkan || $r->total > SaldoPegawai::sisaInsentif($shu, $r->id, true))) {
            return ActionResult::rejected("Insentif SHU {$shu->nomor} tidak lagi mencukupi atau SHU-nya sudah dibatalkan.");
        }

        $nonaktif = SaldoPegawai::kunci($item->pluck('pegawai_id')->all())->where('is_aktif', false);

        if ($nonaktif->isNotEmpty()) {
            return ActionResult::rejected($nonaktif->first()->nama().' sudah nonaktif. Tolak pengajuan ini dan ajukan ulang tanpa penerima tersebut.');
        }

        $tanggal = Carbon::today()->toDateString();
        $jurnal = $this->poster->posting(Koperasi::reward(PetaAkun::muat(), $tanggal, $r->unit_id, $r->total, $shu !== null, "Reward pegawai {$r->nomor}", $r->id));

        foreach ($item as $i) {
            SaldoPegawai::mutasi($i->pegawai_id, $tanggal, 'reward', $i->jumlah, 'reward_pegawai', $r->id, $jurnal->id);
        }

        $r->forceFill([...$putusan, 'status' => StatusDokumen::Disetujui, 'jurnal_id' => $jurnal->id])->save();

        return ActionResult::ok(data: ['id' => $r->id, 'jurnal' => $jurnal->nomor], subject: $r, before: ['status' => 'menunggu'], after: ['status' => 'disetujui', 'total' => $r->total, 'jurnal' => $jurnal->nomor],
            message: "Reward {$r->nomor} disetujui. Saldo ".$item->count().' pegawai bertambah '.Rupiah::format($r->total).'.');
    }
}

<?php

namespace App\Actions\Reward;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumen;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiShu;
use App\Models\Pegawai;
use App\Models\RewardPegawai;
use App\Support\Keuangan\Penomoran;
use App\Support\Keuangan\SaldoPegawai;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ajukan reward untuk satu atau banyak pegawai (D-216). Belum ada jurnal sebelum disetujui. Reward dicatat bruto, tanpa potongan PPh 21. R2.
 *
 * Input: unit_id, sumber (kinerja|shu), koperasi_shu_id? (wajib bila shu), alasan, item: [{pegawai_id, jumlah}]
 */
final class AjukanReward extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ajukan reward pegawai';
    }

    public function permission(): string
    {
        return 'reward.ajukan';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'sumber' => ['required', Rule::in(array_keys(RewardPegawai::SUMBER))],
            'koperasi_shu_id' => ['nullable', 'required_if:sumber,shu', 'prohibited_if:sumber,kinerja', 'integer', 'exists:koperasi_shu,id'],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
            'item' => ['required', 'array', 'min:1', 'max:200'],
            'item.*.pegawai_id' => ['required', 'integer', 'distinct', 'exists:pegawai,id'],
            'item.*.jumlah' => ['required', 'integer', 'min:1', 'max:100000000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unitId = (int) $input['unit_id'];
        $item = collect((array) $input['item'])->mapWithKeys(fn (array $i): array => [(int) $i['pegawai_id'] => (int) $i['jumlah']]);
        $total = (int) $item->sum();
        // Penerima: pegawai unit itu, atau pegawai yayasan yang tidak terikat unit.
        $sah = Pegawai::query()->withoutGlobalScopes(['unit'])->whereKey($item->keys())->where('is_aktif', true)->where(fn ($q) => $q->where('unit_id', $unitId)->orWhereNull('unit_id'))->count();

        if ($sah !== $item->count()) {
            throw ValidationException::withMessages(['item' => 'Penerima harus pegawai aktif di unit ini atau pegawai yayasan.']);
        }

        $shu = null;

        if ($input['sumber'] === 'shu') {
            $shu = KoperasiShu::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['koperasi_shu_id']);

            if ($shu->unit_id !== $unitId || $shu->status !== StatusKoperasi::Disahkan) {
                throw ValidationException::withMessages(['koperasi_shu_id' => 'Pilih SHU unit ini yang sudah disahkan.']);
            }

            if ($total > ($sisa = SaldoPegawai::sisaInsentif($shu, kunci: true))) {
                throw ValidationException::withMessages(['item' => 'Melebihi sisa insentif SHU '.Rupiah::format($sisa).', termasuk pengajuan yang masih menunggu.']);
            }
        }

        $r = RewardPegawai::query()->create(['nomor' => Penomoran::berikut('reward_pegawai', 'RWD-'.now()->year.'-'), 'unit_id' => $unitId, 'sumber' => $input['sumber'], 'koperasi_shu_id' => $shu?->id,
            'tanggal' => Carbon::today()->toDateString(), 'alasan' => $input['alasan'], 'total' => $total, 'status' => StatusDokumen::Menunggu, 'diajukan_oleh' => $actor->userId]);
        $r->item()->createMany($item->map(fn (int $jumlah, int $id): array => ['pegawai_id' => $id, 'jumlah' => $jumlah])->values()->all());

        return ActionResult::ok(data: ['id' => $r->id, 'nomor' => $r->nomor, 'total' => $total], subject: $r, before: [], after: ['nomor' => $r->nomor, 'sumber' => $r->sumber, 'total' => $total, 'item' => $item->all()],
            message: "Reward {$r->nomor} sebesar ".Rupiah::format($total).' untuk '.$item->count().' pegawai menunggu persetujuan.');
    }
}

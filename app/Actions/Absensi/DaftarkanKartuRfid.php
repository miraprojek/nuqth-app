<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\CakupanOrang;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisOrang;
use App\Enums\StatusKartuRfid;
use App\Models\KartuRfid;
use App\Models\Santri;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Daftarkan kartu RFID untuk santri/pegawai (SPEC §6.4). Kartu aktif lama pemiliknya otomatis dinonaktifkan
 * (satu kartu aktif per orang). R2.
 *
 * Input: uid, pemilik_type, pemilik_id, diberikan_pada?, keterangan?.
 */
final class DaftarkanKartuRfid extends Action
{
    use CakupanOrang;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Daftarkan kartu RFID';
    }

    public function permission(): string
    {
        return 'rfid.kelola';
    }

    public function prepare(array $input): array
    {
        $uid = KartuRfid::normalisasiUid($input['uid'] ?? null);

        if ($uid !== null) {
            $input['uid'] = $uid;
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOrang($actor, $input, 'pemilik_type', 'pemilik_id');
    }

    public function rules(array $input): array
    {
        return [
            'uid' => ['required', 'string', 'regex:/^[0-9A-F]{4,32}$/'],
            'pemilik_type' => ['required', Rule::enum(JenisOrang::class)],
            'pemilik_id' => ['required', 'integer'],
            'diberikan_pada' => ['nullable', 'date', 'before_or_equal:today'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = JenisOrang::from((string) $input['pemilik_type']);
        $orang = $jenis->cari((int) $input['pemilik_id']) ?? throw ValidationException::withMessages(['pemilik_id' => $jenis->getLabel().' tidak ditemukan.']);
        $nama = $orang instanceof Santri ? $orang->nama : $orang->nama();
        $ada = KartuRfid::query()->withoutGlobalScopes()->withTrashed()->where('uid', $input['uid'])->first();

        if ($ada !== null) {
            throw ValidationException::withMessages(['uid' => "Kartu {$ada->uid} sudah terdaftar atas nama {$ada->namaOrang()} ({$ada->status->getLabel()})."]);
        }

        $diganti = KartuRfid::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('pemilik_type', $jenis->value)->where('pemilik_id', $orang->id)->where('status', StatusKartuRfid::Aktif->value)
            ->get();

        foreach ($diganti as $k) {
            $k->fill(['status' => StatusKartuRfid::Nonaktif, 'keterangan' => "Diganti kartu {$input['uid']}"])->save();
        }

        $kartu = KartuRfid::query()->create([
            'uid' => $input['uid'],
            'pemilik_type' => $jenis,
            'pemilik_id' => $orang->id,
            'unit_id' => $orang->unit_id,
            'status' => StatusKartuRfid::Aktif,
            'diberikan_pada' => $input['diberikan_pada'] ?? now()->toDateString(),
            'keterangan' => ($input['keterangan'] ?? null) ?: null,
        ]);

        return ActionResult::ok(
            data: ['id' => $kartu->id, 'uid' => $kartu->uid, 'kartu_lama_dinonaktifkan' => $diganti->pluck('uid')->all()],
            subject: $kartu,
            before: $diganti->isEmpty() ? [] : ['kartu_aktif_lama' => $diganti->pluck('uid')->all()],
            after: ['uid' => $kartu->uid, 'pemilik_type' => $jenis->value, 'pemilik_id' => $orang->id],
            message: "Kartu {$kartu->uid} terdaftar untuk {$nama}.",
        );
    }
}

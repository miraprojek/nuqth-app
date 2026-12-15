<?php

namespace App\Actions\Sarpras;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PemeliharaanJadwal;

/** Jadwal pemeliharaan berkala (servis AC, genset, pompa…) per barang/ruang. R1. */
final class SimpanJadwalPemeliharaan extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jadwal pemeliharaan';
    }

    public function permission(): string
    {
        return 'sarpras.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'pemeliharaan_jadwal_id' => ['nullable', 'integer', 'exists:pemeliharaan_jadwal,id'],
            'inventaris_id' => ['nullable', 'integer', 'exists:inventaris,id'],
            'ruang_id' => ['nullable', 'integer', 'exists:ruang,id'],
            'nama' => ['required', 'string', 'max:150'],
            'interval_hari' => ['required', 'integer', 'between:1,3650'],
            'berikutnya' => ['required', 'date_format:Y-m-d'],
            'pj_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['inventaris_id', 'ruang_id', 'nama', 'interval_hari', 'berikutnya', 'pj_user_id', 'aktif']));

        if (isset($input['pemeliharaan_jadwal_id'])) {
            $j = PemeliharaanJadwal::query()->findOrFail((int) $input['pemeliharaan_jadwal_id']);
            [$before, $after] = $this->ubahModel($j, $data);

            return ActionResult::ok(data: ['id' => $j->id], subject: $j, before: $before, after: $after, message: 'Jadwal pemeliharaan diperbarui.');
        }

        $j = PemeliharaanJadwal::query()->create([...$data, 'aktif' => (bool) ($input['aktif'] ?? true)]);

        return ActionResult::ok(data: ['id' => $j->id], subject: $j, before: [], after: ['nama' => $j->nama, 'berikutnya' => $j->berikutnya->toDateString()],
            message: 'Jadwal pemeliharaan ditambahkan.');
    }
}

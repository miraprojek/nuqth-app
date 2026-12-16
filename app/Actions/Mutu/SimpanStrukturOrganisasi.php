<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\StrukturOrganisasi;
use Illuminate\Validation\Rule;

/** Jabatan dalam struktur organisasi pondok/unit beserta SK & atasan (SPEC §6.9 Administrasi Pondok). R1. */
final class SimpanStrukturOrganisasi extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan struktur organisasi';
    }

    public function permission(): string
    {
        return 'mutu.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, StrukturOrganisasi::class, self::id($input, 'struktur_organisasi_id'));
    }

    public function rules(array $input): array
    {
        return [
            'struktur_organisasi_id' => ['nullable', 'integer', 'exists:struktur_organisasi,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'jabatan' => ['required', 'string', 'max:150'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'nama_pejabat' => ['nullable', 'string', 'max:150'],
            'atasan_id' => ['nullable', 'integer', Rule::exists('struktur_organisasi', 'id')->whereNull('deleted_at'), Rule::notIn([$input['struktur_organisasi_id'] ?? 0])],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:999'],
            'nomor_sk' => ['nullable', 'string', 'max:100'],
            'mulai' => ['nullable', 'date_format:Y-m-d'],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['unit_id', 'jabatan', 'user_id', 'nama_pejabat', 'atasan_id', 'nomor_sk', 'mulai', 'selesai']));
        $data['urutan'] = (int) ($input['urutan'] ?? 0);

        if (isset($input['struktur_organisasi_id'])) {
            $s = StrukturOrganisasi::query()->findOrFail((int) $input['struktur_organisasi_id']);
            [$before, $after] = $this->ubahModel($s, $data);

            return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: $before, after: $after, message: 'Jabatan '.$s->jabatan.' diperbarui.');
        }

        $s = StrukturOrganisasi::query()->create($data);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: [], after: ['jabatan' => $s->jabatan], message: 'Jabatan '.$s->jabatan.' ditambahkan.');
    }
}

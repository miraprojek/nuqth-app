<?php

namespace App\Actions\Komunikasi\Evoting;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Evoting;
use App\Models\EvotingKandidat;

/**
 * Siapkan pemilihan (OSIS/ketua asrama): kandidat + cakupan pemilih (santri aktif per unit/kelas dan/atau
 * pengguna per peran). Hanya draf yang dapat diubah. R1.
 */
final class SimpanEvoting extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan e-voting';
    }

    public function permission(): string
    {
        return 'evoting.kelola';
    }

    public function feature(): string
    {
        return 'evoting';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, Evoting::class, self::id($input, 'evoting_id'));
    }

    public function rules(array $input): array
    {
        return [
            'evoting_id' => ['nullable', 'integer', 'exists:evoting,id'],
            'judul' => ['required', 'string', 'max:191'],
            'deskripsi' => ['nullable', 'string', 'max:3000'],
            'mulai' => ['nullable', 'date'],
            'selesai' => ['nullable', 'date', 'after:mulai'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'pemilih_kelas_ids' => ['nullable', 'array'],
            'pemilih_kelas_ids.*' => ['integer', 'exists:kelas,id'],
            'pemilih_semua_santri' => ['sometimes', 'boolean'],
            'pemilih_peran' => ['nullable', 'array'],
            'pemilih_peran.*' => ['string'],
            'kandidat' => ['required', 'array', 'min:2', 'max:20'],
            'kandidat.*.nama' => ['required', 'string', 'max:191'],
            'kandidat.*.visi_misi' => ['nullable', 'string', 'max:3000'],
            'kandidat.*.santri_id' => ['nullable', 'integer', 'exists:santri,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $cakupan = ['kelas_ids' => array_map('intval', $input['pemilih_kelas_ids'] ?? []), 'semua_santri' => (bool) ($input['pemilih_semua_santri'] ?? false),
            'peran' => array_values($input['pemilih_peran'] ?? [])];

        if ($cakupan['kelas_ids'] === [] && ! $cakupan['semua_santri'] && $cakupan['peran'] === []) {
            return ActionResult::rejected('Tentukan siapa pemilihnya (kelas, seluruh santri unit, atau peran).');
        }

        $data = ['judul' => $input['judul'], 'deskripsi' => $input['deskripsi'] ?? null, 'mulai' => $input['mulai'] ?? null,
            'selesai' => $input['selesai'] ?? null, 'unit_id' => $input['unit_id'] ?? null, 'cakupan' => $cakupan];

        if (isset($input['evoting_id'])) {
            $e = Evoting::query()->lockForUpdate()->findOrFail((int) $input['evoting_id']);

            if ($e->status !== StatusLayanan::Draf) {
                return ActionResult::rejected('Pemilihan yang sudah dibuka tidak dapat diubah.');
            }

            $e->fill($data)->save();
            $e->kandidat()->delete();
        } else {
            $e = Evoting::query()->create([...$data, 'status' => StatusLayanan::Draf]);
        }

        foreach (array_values($input['kandidat']) as $i => $k) {
            EvotingKandidat::query()->create(['evoting_id' => $e->id, 'nomor_urut' => $i + 1, 'nama' => $k['nama'],
                'visi_misi' => $k['visi_misi'] ?? null, 'santri_id' => $k['santri_id'] ?? null]);
        }

        return ActionResult::ok(data: ['id' => $e->id], subject: $e, before: [], after: ['judul' => $e->judul, 'kandidat' => count($input['kandidat'])],
            message: 'Pemilihan disimpan.');
    }
}

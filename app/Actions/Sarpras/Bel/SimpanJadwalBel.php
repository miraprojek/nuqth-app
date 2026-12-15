<?php

namespace App\Actions\Sarpras\Bel;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BelJadwal;
use App\Models\BelProfil;

/**
 * Simpan jadwal bel sebuah profil untuk satu atau beberapa hari sekaligus (1=Senin … 7=Ahad): baris jam yang
 * sama diperbarui, jam baru ditambahkan; `ganti` = hapus jadwal lain pada hari-hari tsb. R1.
 * Input: bel_profil_id, hari[], baris[]{jam, label, bel_suara_id?, teks_tts?, aktif?}, ganti?
 */
final class SimpanJadwalBel extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jadwal bel';
    }

    public function permission(): string
    {
        return 'bel.kelola';
    }

    public function feature(): string
    {
        return 'bel_digital';
    }

    public function rules(array $input): array
    {
        return [
            'bel_profil_id' => ['required', 'integer', 'exists:bel_profil,id'],
            'hari' => ['required', 'array', 'min:1'],
            'hari.*' => ['integer', 'between:1,7', 'distinct'],
            'baris' => ['required', 'array', 'min:1', 'max:60'],
            'baris.*.jam' => ['required', 'date_format:H:i'],
            'baris.*.label' => ['required', 'string', 'max:100'],
            'baris.*.bel_suara_id' => ['nullable', 'integer', 'exists:bel_suara,id'],
            'baris.*.teks_tts' => ['nullable', 'string', 'max:500'],
            'baris.*.aktif' => ['sometimes', 'boolean'],
            'ganti' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $profil = BelProfil::query()->findOrFail((int) $input['bel_profil_id']);
        $jamList = array_map(fn (array $b): string => $b['jam'].':00', $input['baris']);

        if (count($jamList) !== count(array_unique($jamList))) {
            return ActionResult::rejected('Ada jam yang ganda dalam daftar.');
        }

        $hapus = 0;
        foreach ($input['hari'] as $hari) {
            if ((bool) ($input['ganti'] ?? false)) {
                $hapus += BelJadwal::query()->where('bel_profil_id', $profil->id)->where('hari', $hari)->whereNotIn('jam', $jamList)->delete();
            }

            foreach ($input['baris'] as $b) {
                BelJadwal::query()->updateOrCreate(['bel_profil_id' => $profil->id, 'hari' => (int) $hari, 'jam' => $b['jam'].':00'],
                    ['label' => $b['label'], 'bel_suara_id' => $b['bel_suara_id'] ?? null, 'teks_tts' => ($b['teks_tts'] ?? null) ?: null, 'aktif' => (bool) ($b['aktif'] ?? true)]);
            }
        }

        return ActionResult::ok(data: ['bel_profil_id' => $profil->id], subject: $profil, before: [],
            after: ['hari' => array_map('intval', $input['hari']), 'baris' => count($input['baris']), 'dihapus' => $hapus],
            message: count($input['baris']).' jadwal bel disimpan untuk '.count($input['hari']).' hari.');
    }
}

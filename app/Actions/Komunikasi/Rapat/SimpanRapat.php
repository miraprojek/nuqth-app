<?php

namespace App\Actions\Komunikasi\Rapat;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Rapat;
use App\Models\RapatPeserta;

/** Jadwalkan/ubah rapat beserta daftar peserta. R1. Input: rapat_id?, judul, agenda?, mulai, selesai?, tempat?, pimpinan_id?, peserta[], unit_id? */
final class SimpanRapat extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan rapat';
    }

    public function permission(): string
    {
        return 'rapat.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'rapat_id' => ['nullable', 'integer', 'exists:rapat,id'],
            'judul' => ['required', 'string', 'max:191'],
            'agenda' => ['nullable', 'string', 'max:5000'],
            'mulai' => ['required', 'date'],
            'selesai' => ['nullable', 'date', 'after:mulai'],
            'tempat' => ['nullable', 'string', 'max:150'],
            'pimpinan_id' => ['nullable', 'integer', 'exists:users,id'],
            'peserta' => ['required', 'array', 'min:1', 'max:300'],
            'peserta.*' => ['integer', 'distinct', 'exists:users,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['judul', 'agenda', 'mulai', 'selesai', 'tempat', 'pimpinan_id', 'unit_id']));
        $peserta = array_map('intval', $input['peserta']);

        if (isset($input['rapat_id'])) {
            $r = Rapat::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['rapat_id']);

            if ($r->status !== StatusLayanan::Dijadwalkan) {
                return ActionResult::rejected('Rapat yang sudah selesai/dibatalkan tidak dapat diubah.');
            }

            [$before, $after] = $this->ubahModel($r, $data);
        } else {
            $r = Rapat::query()->create([...$data, 'status' => StatusLayanan::Dijadwalkan]);
            [$before, $after] = [[], ['judul' => $r->judul, 'mulai' => (string) $r->mulai]];
        }

        RapatPeserta::query()->where('rapat_id', $r->id)->whereNotIn('user_id', $peserta)->delete();
        foreach ($peserta as $uid) {
            RapatPeserta::query()->firstOrCreate(['rapat_id' => $r->id, 'user_id' => $uid]);
        }

        return ActionResult::ok(data: ['id' => $r->id], subject: $r, before: $before, after: $after + ['peserta' => count($peserta)],
            message: 'Rapat disimpan ('.count($peserta).' peserta).');
    }
}

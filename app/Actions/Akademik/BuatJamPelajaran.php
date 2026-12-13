<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\JamPelajaran;

/** Menambah jam pelajaran pada profil pagi/sore/malam sebuah unit (SPEC §6.1). R2. */
final class BuatJamPelajaran extends Action
{
    use AturanJamPelajaran, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah jam pelajaran';
    }

    public function permission(): string
    {
        return 'jadwal.create';
    }

    public function prepare(array $input): array
    {
        return $this->normalkanJam($input);
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        $profil = isset($input['profil']) && is_string($input['profil']) ? $input['profil'] : null;

        return $this->aturanJam(self::id($input, 'unit_id'), $profil, null);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $this->pastikanTidakBeririsan((int) $input['unit_id'], (string) $input['profil'], (string) $input['mulai'], (string) $input['selesai'], null);

        $jam = JamPelajaran::query()->create([...$input, 'is_istirahat' => (bool) ($input['is_istirahat'] ?? false)]);

        return ActionResult::ok(
            data: ['id' => $jam->id],
            subject: $jam,
            before: [],
            after: $this->nilaiModel($jam, JamPelajaran::KOLOM),
            message: "{$jam->label()} ditambahkan.",
        );
    }
}

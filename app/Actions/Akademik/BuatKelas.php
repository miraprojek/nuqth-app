<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\ProfilJam;
use App\Models\Kelas;

/** Menambah kelas/rombel pada tahun ajaran sebuah unit (SPEC §6.1). R2. */
final class BuatKelas extends Action
{
    use AturanKelas, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah kelas';
    }

    public function permission(): string
    {
        return 'kelas.create';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return $this->aturanKelas(self::id($input, 'tahun_ajaran_id'), null);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $this->pastikanKelasKonsisten($input, null);

        $kelas = Kelas::query()->create([...$input, ...$this->rombel($input, null), 'profil_jam' => $input['profil_jam'] ?? ProfilJam::Pagi->value]);

        return ActionResult::ok(
            data: ['id' => $kelas->id],
            subject: $kelas,
            before: [],
            after: $this->nilaiModel($kelas, Kelas::KOLOM),
            message: "Kelas {$kelas->nama} ditambahkan.",
        );
    }
}

<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TahunAjaran;

/**
 * Menjadikan satu tahun ajaran aktif; tahun ajaran aktif lain di unit yang sama dinonaktifkan.
 * Hanya satu aktif per unit (SPEC §6.1, D-018). R3.
 */
final class AktifkanTahunAjaran extends Action
{
    use MenargetkanTahunAjaran;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Aktifkan tahun ajaran';
    }

    public function permission(): string
    {
        return 'tahun_ajaran.aktifkan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehAksesTahunAjaran($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'tahun_ajaran_id' => ['required', 'integer', $this->aturanTahunAjaranId()],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ta = $this->tahunAjaranTerbuka($input);

        if ($ta->is_aktif) {
            return ActionResult::ok(
                data: ['id' => $ta->id],
                before: [],
                after: [],
                warnings: ["Tahun ajaran {$ta->nama} sudah aktif."],
            );
        }

        $sebelumnya = TahunAjaran::query()
            ->where('unit_id', $ta->unit_id)
            ->where('is_aktif', true)
            ->first();

        // Nonaktifkan dulu agar unique index aktif_unit_id tidak bentrok.
        $sebelumnya?->update(['is_aktif' => false]);
        $ta->update(['is_aktif' => true]);

        return ActionResult::ok(
            data: ['id' => $ta->id, 'sebelumnya_id' => $sebelumnya?->id],
            subject: $ta,
            before: ['tahun_ajaran_aktif' => $sebelumnya?->nama],
            after: ['tahun_ajaran_aktif' => $ta->nama],
            message: "Tahun ajaran {$ta->nama} sekarang aktif.",
        );
    }
}

<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;

/**
 * Menutup tahun ajaran: tidak aktif lagi dan tidak dapat diubah. R3.
 */
final class TutupTahunAjaran extends Action
{
    use MenargetkanTahunAjaran;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Tutup tahun ajaran';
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
        $before = ['is_aktif' => $ta->is_aktif, 'ditutup_pada' => null];

        $ta->update(['is_aktif' => false, 'ditutup_pada' => now()]);

        return ActionResult::ok(
            data: ['id' => $ta->id],
            subject: $ta,
            before: $before,
            after: ['is_aktif' => false, 'ditutup_pada' => $ta->ditutup_pada?->toDateTimeString()],
            message: "Tahun ajaran {$ta->nama} ditutup.",
        );
    }
}

<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianKejadian;
use Illuminate\Validation\Rule;

/**
 * Mencatat peserta meninggalkan layar ujian (pindah tab/aplikasi). Tidak memblokir pengerjaan;
 * pengawas melihat hitungannya di layar pengawasan. Jejak ada di `ujian_kejadian` (tanpa audit log). R1.
 */
final class CatatKejadianCbt extends Action
{
    use KonteksPeserta;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat kejadian CBT';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $this->bolehPeserta($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'peserta_id' => ['required', 'integer'],
            'sesi_id' => ['required', 'string', 'max:100'],
            'jenis' => ['required', Rule::in(['pindah_tab'])],
            'detik' => ['nullable', 'integer', 'min:0', 'max:86400'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $peserta = $this->pesertaAktif($actor, $input, izinkanJeda: true);
        $peserta->increment('pindah_tab');
        UjianKejadian::query()->create([
            'ujian_peserta_id' => $peserta->id,
            'jenis' => 'pindah_tab',
            'keterangan' => isset($input['detik']) ? 'Keluar '.(int) $input['detik'].' detik' : null,
            'pada' => now(),
        ]);

        return ActionResult::ok(data: ['pindah_tab' => $peserta->pindah_tab], before: [], after: []);
    }
}

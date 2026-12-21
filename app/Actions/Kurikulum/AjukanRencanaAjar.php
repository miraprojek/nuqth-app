<?php

namespace App\Actions\Kurikulum;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusRencanaAjar;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Ajukan RPP / I'dad Tadris untuk disetujui; bagian wajib harus terisi (Tahap 12B, D-141). R1. Input: rencana_ajar_id. */
final class AjukanRencanaAjar extends Action
{
    use MengelolaRencanaAjar, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return "Ajukan RPP / I'dad Tadris";
    }

    public function permission(): string
    {
        return 'rencana_ajar.buat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehSusun($actor, self::mapelKelas(self::rencana(self::id($input, 'rencana_ajar_id'))?->mapel_kelas_id));
    }

    public function rules(array $input): array
    {
        return ['rencana_ajar_id' => ['required', 'integer', Rule::exists('rencana_ajar', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $rencana = self::rencana((int) $input['rencana_ajar_id']) ?? throw ValidationException::withMessages(['rencana_ajar_id' => 'Rencana ajar tidak ditemukan.']);

        if (! $rencana->status->bisaDiubah()) {
            throw ValidationException::withMessages(['rencana_ajar_id' => "Rencana ajar sudah {$rencana->status->getLabel()}."]);
        }

        $kurang = $rencana->bagianKosong();

        if (! $rencana->butir()->exists()) {
            $kurang[] = 'Butir silabus';
        }

        if ($kurang !== []) {
            throw ValidationException::withMessages(['rencana_ajar_id' => 'Lengkapi dulu: '.implode(', ', $kurang).'.']);
        }

        [$before, $after] = $this->ubahModel($rencana, ['status' => StatusRencanaAjar::Diajukan, 'diajukan_pada' => now()]);

        return ActionResult::ok(data: ['id' => $rencana->id], subject: $rencana, before: $before, after: $after, message: "{$rencana->jenis->getLabel()} diajukan untuk disetujui.");
    }
}

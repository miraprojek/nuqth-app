<?php

namespace App\Actions\Potensi\Portal;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLembarPotensi;
use App\Models\PotensiLembar;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PengolahHasil;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Simpan otomatis peta jawaban lengkap. Idempoten; kiriman terlambat setelah selesai ditolak. Tanpa audit per simpan (pola D-060). R1. */
final class SimpanAutosavePotensi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jawaban angket';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return AksesPotensi::bolehLembar($actor, PotensiLembar::query()->withoutGlobalScope('unit')->find(self::id($input, 'lembar_id')));
    }

    public function rules(array $input): array
    {
        return [
            'lembar_id' => ['required', 'integer', Rule::exists('potensi_lembar', 'id')->whereNull('deleted_at')],
            'jawaban' => ['present', 'array', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['lembar_id']);

        if ($lembar->status !== StatusLembarPotensi::Proses) {
            throw ValidationException::withMessages(['lembar_id' => 'Angket ini sudah dikirim atau direset.']);
        }

        if ($lembar->sesi->jendela() !== 'BERLANGSUNG' || $lembar->habisWaktu()) {
            throw ValidationException::withMessages(['lembar_id' => 'Waktu pengisian sudah berakhir.']);
        }

        PersetujuanPotensi::pastikan($lembar->santri_id, $lembar->sesi->instrumen->jenis_analisis, 'lembar_id');
        $jawaban = PengolahHasil::bersihkan($lembar->sesi->instrumen, $input['jawaban']);
        $progres = (int) floor(count($jawaban) * 100 / max(1, count($lembar->urutan)));
        $lembar->update(['jawaban' => $jawaban, 'progres' => min(100, $progres)]);

        return ActionResult::ok(data: ['progres' => $lembar->progres, 'terjawab' => count($jawaban), 'jumlah' => count($lembar->urutan)], before: [], after: []);
    }
}

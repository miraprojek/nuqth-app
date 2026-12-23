<?php

namespace App\Actions\Potensi\Portal;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\RespondenPotensi;
use App\Enums\StatusLembarPotensi;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Buka atau lanjutkan lembar angket milik pengisi (santri, wali, atau guru). Aman dipanggil berulang. R1. */
final class MulaiLembarPotensi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Mulai angket potensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $sesi = PotensiSesi::query()->withoutGlobalScope('unit')->find(self::id($input, 'sesi_id'));

        return $sesi !== null && AksesPotensi::bolehMengisi($actor, $sesi, (int) self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'sesi_id' => ['required', 'integer', Rule::exists('potensi_sesi', 'id')->whereNull('deleted_at')],
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        // Kunci sesi: dua ketukan "Mulai" bersamaan tidak membuat dua lembar.
        $sesi = PotensiSesi::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['sesi_id']);
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);
        PersetujuanPotensi::pastikan($santri->id, $sesi->instrumen->jenis_analisis);
        $penilai = $sesi->responden === RespondenPotensi::Santri ? null : $actor->userId;
        $slot = PotensiLembar::buatSlot($sesi->id, $santri->id, $sesi->responden, $penilai);
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->where('slot', $slot)->first();

        if ($lembar !== null) {
            return ActionResult::ok(data: ['lembar_id' => $lembar->id, 'status' => $lembar->status->value], before: [], after: []);
        }

        if ($sesi->jendela() !== 'BERLANGSUNG' || ($sesi->selesai !== null && now()->gt($sesi->selesai))) {
            throw ValidationException::withMessages(['sesi_id' => 'Sesi angket ini belum dibuka atau sudah berakhir.']);
        }

        $urutan = $sesi->instrumen->butirPakai()->pluck('kode_butir');
        $lembar = PotensiLembar::query()->create([
            'unit_id' => $sesi->unit_id, 'sesi_id' => $sesi->id, 'santri_id' => $santri->id, 'kelas_id' => AksesPotensi::kelasBeku($sesi, $santri),
            'responden' => $sesi->responden, 'penilai_user_id' => $penilai, 'slot' => $slot, 'jawaban' => [],
            'urutan' => ($sesi->acak_soal ? $urutan->shuffle() : $urutan)->values()->all(),
            'progres' => 0, 'mulai_at' => now(), 'status' => StatusLembarPotensi::Proses, 'sumber' => 'DARING',
            'device' => $actor->userAgent === null ? null : mb_substr($actor->userAgent, 0, 150),
        ]);

        return ActionResult::ok(data: ['lembar_id' => $lembar->id, 'status' => $lembar->status->value], subject: $lembar, before: [], after: ['sesi_id' => $sesi->id, 'santri_id' => $santri->id]);
    }
}

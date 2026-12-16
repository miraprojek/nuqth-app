<?php

namespace App\Actions\Kinerja;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSupervisi;
use App\Kinerja\SkorKinerja;
use App\Models\Supervisi;
use Illuminate\Validation\ValidationException;

/**
 * Catat hasil supervisi: skor tiap butir instrumen (1–4) → nilai 0–100 berbobot, catatan & tindak lanjut.
 * Hasil yang sudah selesai tidak diubah lagi (jadwalkan supervisi ulang). R1.
 */
final class CatatHasilSupervisi extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat hasil supervisi';
    }

    public function permission(): string
    {
        return 'kinerja.supervisi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Supervisi::class, self::id($input, 'supervisi_id'));
    }

    public function rules(array $input): array
    {
        return [
            'supervisi_id' => ['required', 'integer', 'exists:supervisi,id'],
            'skor' => ['required', 'array', 'min:1'],
            'skor.*' => ['required', 'integer', 'min:'.SkorKinerja::SKOR_MIN, 'max:'.SkorKinerja::SKOR_MAKS],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'tindak_lanjut' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = Supervisi::query()->with('instrumen', 'pegawai')->findOrFail((int) $input['supervisi_id']);
        if ($s->status !== StatusSupervisi::Terjadwal) {
            return ActionResult::rejected('Supervisi ini sudah '.mb_strtolower($s->status->getLabel()).'.');
        }
        $butir = (array) $s->instrumen->butir;
        $kurang = array_diff(array_column($butir, 'kode'), array_keys((array) $input['skor']));
        if ($kurang !== []) {
            throw ValidationException::withMessages(['skor' => 'Skor belum diisi untuk butir: '.implode(', ', $kurang).'.']);
        }
        $skor = array_intersect_key(array_map('intval', (array) $input['skor']), array_flip(array_column($butir, 'kode')));
        $nilai = SkorKinerja::berbobot($butir, $skor);

        $s->forceFill([
            'skor' => $skor, 'nilai' => $nilai, 'catatan' => $input['catatan'] ?? null, 'tindak_lanjut' => $input['tindak_lanjut'] ?? null,
            'status' => StatusSupervisi::Selesai, 'selesai_pada' => now(),
        ])->save();

        return ActionResult::ok(data: ['id' => $s->id, 'nilai' => $nilai], subject: $s, before: ['status' => 'terjadwal'], after: ['status' => 'selesai', 'nilai' => $nilai],
            message: 'Hasil supervisi '.$s->pegawai->nama().' tersimpan: nilai '.number_format($nilai, 1, ',', '.').'.');
    }
}

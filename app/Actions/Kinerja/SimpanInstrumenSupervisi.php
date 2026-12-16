<?php

namespace App\Actions\Kinerja;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SupervisiInstrumen;

/** Tambah/ubah instrumen supervisi akademik: butir {kode, aspek, bobot}, skor tiap butir 1–4 (SPEC §6.8). R1. */
final class SimpanInstrumenSupervisi extends Action
{
    use CakupanUnit, MengubahModel;

    public const JENIS = ['pembelajaran' => 'Pembelajaran di kelas', 'administrasi' => 'Administrasi pembelajaran', 'kepribadian' => 'Kepribadian & sosial'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan instrumen supervisi';
    }

    public function permission(): string
    {
        return 'kinerja.supervisi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, SupervisiInstrumen::class, self::id($input, 'supervisi_instrumen_id'));
    }

    public function rules(array $input): array
    {
        return [
            'supervisi_instrumen_id' => ['nullable', 'integer', 'exists:supervisi_instrumen,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'nama' => ['required', 'string', 'max:150'],
            'jenis' => ['required', 'in:'.implode(',', array_keys(self::JENIS))],
            'butir' => ['required', 'array', 'min:1', 'max:60'],
            'butir.*.kode' => ['required', 'string', 'max:10', 'distinct'],
            'butir.*.aspek' => ['required', 'string', 'max:255'],
            'butir.*.bobot' => ['required', 'integer', 'min:1', 'max:10'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $butir = array_values(array_map(fn (array $b): array => ['kode' => (string) $b['kode'], 'aspek' => (string) $b['aspek'], 'bobot' => (int) $b['bobot']], (array) $input['butir']));
        $data = ['unit_id' => $input['unit_id'] ?? null, 'nama' => $input['nama'], 'jenis' => $input['jenis'], 'butir' => $butir, 'is_aktif' => (bool) ($input['is_aktif'] ?? true)];

        if (isset($input['supervisi_instrumen_id'])) {
            $i = SupervisiInstrumen::query()->findOrFail((int) $input['supervisi_instrumen_id']);
            [$before, $after] = $this->ubahModel($i, $data);

            return ActionResult::ok(data: ['id' => $i->id], subject: $i, before: $before, after: $after, message: 'Instrumen supervisi diperbarui.');
        }

        $i = SupervisiInstrumen::query()->create($data);

        return ActionResult::ok(data: ['id' => $i->id], subject: $i, before: [], after: ['nama' => $i->nama, 'butir' => count($butir)], message: 'Instrumen supervisi dibuat.');
    }
}

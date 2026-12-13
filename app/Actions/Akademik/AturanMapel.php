<?php

namespace App\Actions\Akademik;

use App\Enums\BahasaPengantar;
use App\Enums\KelompokMapel;
use Illuminate\Validation\Rule;

trait AturanMapel
{
    /** @return array<string, mixed> */
    protected function aturanMapel(?int $unitId, ?int $abaikanId): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'kode' => [
                'required', 'string', 'max:20', 'alpha_dash',
                Rule::unique('mapel', 'kode')->where('unit_id', $unitId)->whereNull('deleted_at')->ignore($abaikanId),
            ],
            'nama' => ['required', 'string', 'max:100'],
            'nama_arab' => ['nullable', 'string', 'max:100'],
            'kelompok' => ['required', Rule::enum(KelompokMapel::class)],
            'kkm' => ['required', 'integer', 'min:0', 'max:100'],
            'bahasa_pengantar' => ['required', Rule::enum(BahasaPengantar::class)],
            'urutan' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ];
    }
}

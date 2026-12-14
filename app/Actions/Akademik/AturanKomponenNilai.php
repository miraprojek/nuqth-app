<?php

namespace App\Actions\Akademik;

use App\Enums\KelompokMapel;
use Illuminate\Validation\Rule;

trait AturanKomponenNilai
{
    /** @return array<string, mixed> */
    protected function aturanKomponen(?int $unitId, ?int $abaikanId): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'kode' => [
                'required', 'string', 'max:20', 'alpha_dash',
                Rule::unique('komponen_nilai', 'kode')->where('unit_id', $unitId)->whereNull('deleted_at')->ignore($abaikanId),
            ],
            'nama' => ['required', 'string', 'max:60'],
            'nama_arab' => ['nullable', 'string', 'max:60'],
            'bobot' => ['required', 'integer', 'min:0', 'max:100'],
            'urutan' => ['sometimes', 'integer', 'min:0', 'max:99'],
            'berlaku_untuk' => ['nullable', 'array'],
            'berlaku_untuk.*' => [Rule::enum(KelompokMapel::class)],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }
}

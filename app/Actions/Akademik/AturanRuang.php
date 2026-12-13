<?php

namespace App\Actions\Akademik;

use Illuminate\Validation\Rule;

trait AturanRuang
{
    /** @return array<string, mixed> */
    protected function aturanRuang(?int $abaikanId): array
    {
        return [
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'kode' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('ruang', 'kode')->ignore($abaikanId)],
            'nama' => ['required', 'string', 'max:100'],
            'kapasitas' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }
}

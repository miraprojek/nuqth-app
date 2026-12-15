<?php

namespace App\Actions\Akademik;

use App\Models\Ruang;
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
            // Sarpras (Fase 8).
            'jenis' => ['nullable', Rule::in(array_keys(Ruang::JENIS))],
            'gedung' => ['nullable', 'string', 'max:60'],
            'lantai' => ['nullable', 'string', 'max:10'],
            'pj_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ];
    }
}

<?php

namespace App\Actions\Organisasi;

use App\Enums\Jenjang;
use Illuminate\Validation\Rule;

/**
 * Aturan validasi bersama untuk BuatUnit & UbahUnit.
 */
trait AturanUnit
{
    /**
     * @return array<string, mixed>
     */
    protected function aturanUnit(?int $abaikanId): array
    {
        $wajib = $abaikanId === null ? 'required' : 'sometimes';

        return [
            'kode' => [$wajib, 'string', 'max:20', 'alpha_dash', Rule::unique('units', 'kode')->ignore($abaikanId)],
            'nama' => [$wajib, 'string', 'max:150'],
            'jenjang' => [$wajib, Rule::enum(Jenjang::class)],
            'npsn' => ['sometimes', 'nullable', 'digits:8', Rule::unique('units', 'npsn')->ignore($abaikanId)],
            'kepala_user_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'kurikulum' => ['sometimes', 'nullable', 'string', 'max:100'],
            'alamat' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}

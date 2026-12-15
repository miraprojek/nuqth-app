<?php

namespace App\Actions\Akademik;

use App\Enums\Semester;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Aturan validasi bersama BuatTahunAjaran & UbahTahunAjaran.
 */
trait AturanTahunAjaran
{
    /**
     * @return array<string, mixed>
     */
    protected function aturanTahunAjaran(?int $unitId, ?int $abaikanId, bool $wajib): array
    {
        $req = $wajib ? 'required' : 'sometimes';

        return [
            'nama' => [
                $req, 'string', 'regex:/^\d{4}\/\d{4}$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    [$awal, $akhir] = array_map('intval', explode('/', (string) $value) + [1 => 0]);

                    if ($akhir !== $awal + 1) {
                        $fail('Nama tahun ajaran harus dua tahun berurutan, mis. 2026/2027.');
                    }
                },
                Rule::unique('tahun_ajaran', 'nama')
                    ->where('unit_id', $unitId)
                    ->whereNull('deleted_at')
                    ->ignore($abaikanId),
            ],
            'mulai' => [$req, 'date'],
            'selesai' => [$req, 'date', 'after:mulai'],
            'semester_aktif' => ['sometimes', Rule::enum(Semester::class)],
        ];
    }
}

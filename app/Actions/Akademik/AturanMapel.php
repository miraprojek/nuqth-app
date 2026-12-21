<?php

namespace App\Actions\Akademik;

use App\Enums\BahasaPengantar;
use App\Enums\KelompokMapel;
use App\Enums\Kesukaran;
use App\Enums\RumpunMapel;
use App\Models\BidangStudi;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MapelKelas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'rumpun' => ['sometimes', $abaikanId === null ? 'nullable' : 'required', Rule::enum(RumpunMapel::class)],
            'is_kokurikuler' => ['sometimes', 'boolean'],
            'bidang_studi_id' => ['sometimes', 'nullable', 'integer', Rule::exists('bidang_studi', 'id')->whereNull('deleted_at')],
            'bobot_sks' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'kkm' => ['required', 'integer', 'min:0', 'max:100'],
            'bahasa_pengantar' => ['required', Rule::enum(BahasaPengantar::class)],
            'urutan' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'kesukaran' => ['sometimes', 'nullable', Rule::enum(Kesukaran::class)],
            'non_tulis' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Rumpun, P5, dan bidang studi harus sejalur; mapel yang sudah diajarkan tidak boleh pindah ke jalur rombel lain (D-136).
     */
    protected function pastikanRumpun(Mapel $mapel): void
    {
        $tipe = $mapel->rumpun->tipeRombel();

        if ($mapel->is_kokurikuler && $mapel->rumpun === RumpunMapel::KepesantrenanTmi) {
            throw ValidationException::withMessages(['is_kokurikuler' => 'Kokurikuler P5 hanya untuk mapel formal.']);
        }

        if ($mapel->bidang_studi_id !== null && BidangStudi::query()->find($mapel->bidang_studi_id)?->jalur !== $tipe) {
            throw ValidationException::withMessages(['bidang_studi_id' => "Bidang studi harus dari jalur {$tipe->getLabel()}."]);
        }

        $diajar = MapelKelas::query()->withoutGlobalScopes()->where('mapel_id', $mapel->id);

        if ($mapel->isDirty('rumpun') && (clone $diajar)->whereIn('kelas_id', Kelas::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('tipe_rombel', '!=', $tipe->value)->select('id'))->exists()) {
            throw ValidationException::withMessages(['rumpun' => 'Mapel masih diajarkan di rombel jalur lain. Lepas dulu dari kelas tersebut.']);
        }

        if ($mapel->isDirty('bobot_sks') && $mapel->bobot_sks === 0 && Jadwal::query()->withoutGlobalScopes()->whereIn('mapel_kelas_id', $diajar->select('id'))->exists()) {
            throw ValidationException::withMessages(['bobot_sks' => 'Mapel masih punya jadwal. Mapel 0 SKS tidak dijadwalkan tersendiri.']);
        }
    }
}

<?php

namespace App\Actions\Akademik;

use App\Enums\ProfilJam;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\TahunAjaran;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait AturanKelas
{
    /** @return array<string, mixed> */
    protected function aturanKelas(?int $tahunAjaranId, ?int $abaikanId): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'tahun_ajaran_id' => ['required', 'integer', Rule::exists('tahun_ajaran', 'id')->whereNull('deleted_at')],
            'tingkat' => ['required', 'integer', 'min:1', 'max:12'],
            'nama' => [
                'required', 'string', 'max:50',
                Rule::unique('kelas', 'nama')->where('tahun_ajaran_id', $tahunAjaranId)->whereNull('deleted_at')->ignore($abaikanId),
            ],
            'wali_kelas_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')->where('is_aktif', true)],
            'ruang_id' => ['nullable', 'integer', Rule::exists('ruang', 'id')->whereNull('deleted_at')],
            'profil_jam' => ['sometimes', Rule::enum(ProfilJam::class)],
            'kapasitas' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Aturan lintas-tabel: tahun ajaran milik unit & belum ditutup, ruang milik unit yang sama
     * (atau ruang bersama), satu pegawai hanya wali bagi satu kelas per tahun ajaran.
     *
     * @param  array<string, mixed>  $data
     */
    protected function pastikanKelasKonsisten(array $data, ?int $abaikanId): void
    {
        $ta = TahunAjaran::query()->withoutGlobalScopes()->findOrFail($data['tahun_ajaran_id']);

        if ($ta->unit_id !== (int) $data['unit_id']) {
            throw ValidationException::withMessages(['tahun_ajaran_id' => 'Tahun ajaran bukan milik unit ini.']);
        }

        if ($ta->isDitutup()) {
            throw ValidationException::withMessages(['tahun_ajaran_id' => "Tahun ajaran {$ta->nama} sudah ditutup."]);
        }

        if (($data['ruang_id'] ?? null) !== null) {
            $ruang = Ruang::query()->withoutGlobalScopes()->findOrFail($data['ruang_id']);

            if ($ruang->unit_id !== null && $ruang->unit_id !== (int) $data['unit_id']) {
                throw ValidationException::withMessages(['ruang_id' => 'Ruang milik unit lain.']);
            }
        }

        if (($data['wali_kelas_id'] ?? null) !== null) {
            $lain = Kelas::query()->withoutGlobalScopes()->whereNull('deleted_at')
                ->where('tahun_ajaran_id', $ta->id)
                ->where('wali_kelas_id', $data['wali_kelas_id'])
                ->when($abaikanId !== null, fn ($q) => $q->whereKeyNot($abaikanId))
                ->first();

            if ($lain !== null) {
                $nama = Pegawai::query()->withoutGlobalScopes()->with('user')->find($data['wali_kelas_id'])?->user->name;

                throw ValidationException::withMessages(['wali_kelas_id' => "{$nama} sudah menjadi wali kelas {$lain->nama} pada tahun ajaran ini."]);
            }
        }
    }
}

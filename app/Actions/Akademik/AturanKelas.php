<?php

namespace App\Actions\Akademik;

use App\Enums\ProfilJam;
use App\Enums\ProgramTmi;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\TahunAjaran;
use App\Models\Unit;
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
            'tipe_rombel' => ['sometimes', 'nullable', Rule::enum(TipeRombel::class)],
            'program' => ['sometimes', 'nullable', Rule::enum(ProgramTmi::class)],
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

    /**
     * Tipe rombel & program yang berlaku (D-135): tipe kosong mengikuti unit/data lama, program hanya untuk
     * rombel pondok, dan rombel Intensif hanya bertingkat 1, 3, atau 6.
     *
     * @param  array<string, mixed>  $data
     * @return array{tipe_rombel: TipeRombel, program: ProgramTmi|null}
     */
    protected function rombel(array $data, ?Kelas $lama): array
    {
        $tipe = $data['tipe_rombel'] ?? null;
        $tipe = $tipe === null || $tipe instanceof TipeRombel ? $tipe : TipeRombel::from((string) $tipe);
        $tipe ??= $lama !== null ? $lama->tipe_rombel : TipeRombel::bawaan(Unit::query()->withoutGlobalScopes()->findOrFail($data['unit_id'])->jenjang);

        $program = $data['program'] ?? null;
        $program = $program === null || $program instanceof ProgramTmi ? $program : ProgramTmi::from((string) $program);
        $program = $tipe === TipeRombel::PondokTmi ? ($program ?? $lama->program ?? ProgramTmi::Biasa) : null;

        if ($program === ProgramTmi::Intensif && ! in_array((int) $data['tingkat'], $program->tingkat(), true)) {
            throw ValidationException::withMessages(['tingkat' => 'Rombel Intensif hanya bertingkat 1, 3, atau 6 (1 Int, 3 Int, 6 Int).']);
        }

        if ($lama !== null && $tipe !== $lama->tipe_rombel && ($lama->anggota()->exists() || $lama->mapelKelas()->exists())) {
            throw ValidationException::withMessages(['tipe_rombel' => 'Jalur rombel tidak dapat diubah karena kelas sudah punya anggota atau mapel. Buat kelas baru.']);
        }

        return ['tipe_rombel' => $tipe, 'program' => $program];
    }
}

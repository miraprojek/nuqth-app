<?php

namespace App\Actions\Santri;

use App\Agent\Actor;
use App\Enums\JenisKelamin;
use App\Models\Santri;
use App\Support\Nik;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Aturan biodata santri, dipakai BuatSantri, UbahSantri, dan ImporSantri.
 */
trait AturanSantri
{
    /**
     * Kolom rahasia yang hanya boleh ditulis pemegang `santri.lihat_nik`.
     *
     * @return list<string>
     */
    protected static function kolomRahasiaSantri(): array
    {
        return ['nik', 'catatan_kesehatan_terbatas'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function normalkanSantri(array $input): array
    {
        if (array_key_exists('nik', $input)) {
            $input['nik'] = Nik::normalkan($input['nik']);
        }

        foreach (['nis', 'nisn', 'nama', 'kode_pos'] as $key) {
            if (isset($input[$key]) && is_scalar($input[$key])) {
                $nilai = trim((string) $input[$key]);
                $input[$key] = $nilai === '' ? null : $nilai;
            }
        }

        if (isset($input['jk']) && is_string($input['jk'])) {
            $input['jk'] = strtoupper(trim($input['jk']));
        }

        return $input;
    }

    /** @param array<string, mixed> $input */
    protected function bolehKolomRahasia(Actor $actor, array $input): bool
    {
        foreach (self::kolomRahasiaSantri() as $key) {
            if (array_key_exists($key, $input) && ! $actor->can('santri.lihat_nik')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  bool  $cekUnikDb  false untuk impor (keunikan diperiksa massal)
     * @return array<string, mixed>
     */
    protected function aturanSantri(?int $unitId, ?int $abaikanId, bool $cekUnikDb = true): array
    {
        $nis = ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9.\/\-]+$/'];
        $nisn = ['nullable', 'digits:10'];
        $nik = ['nullable', 'regex:'.Nik::POLA];

        if ($cekUnikDb) {
            $nis[] = Rule::unique('santri', 'nis')->where('unit_id', $unitId)->ignore($abaikanId);
            $nisn[] = Rule::unique('santri', 'nisn')->ignore($abaikanId);
            $nik[] = $this->nikSantriUnik($abaikanId);
        }

        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'nis' => $nis,
            'nisn' => $nisn,
            'nik' => $nik,
            'nama' => ['required', 'string', 'max:150'],
            'nama_panggilan' => ['nullable', 'string', 'max:50'],
            'jk' => ['required', Rule::enum(JenisKelamin::class)],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date', 'before:today', 'after:1950-01-01'],
            'anak_ke' => ['nullable', 'integer', 'min:1', 'max:30'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'desa' => ['nullable', 'string', 'max:100'],
            'kecamatan' => ['nullable', 'string', 'max:100'],
            'kabupaten' => ['nullable', 'string', 'max:100'],
            'provinsi' => ['nullable', 'string', 'max:100'],
            'kode_pos' => ['nullable', 'digits:5'],
            'asal_sekolah' => ['nullable', 'string', 'max:150'],
            'tanggal_masuk' => ['nullable', 'date'],
            'catatan_kesehatan_terbatas' => ['nullable', 'string', 'max:2000'],
            'foto' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function nikSantriUnik(?int $abaikanId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($abaikanId): void {
            $ada = Santri::query()->withoutGlobalScopes()
                ->where('nik_hash', Nik::hash(is_string($value) ? $value : null))
                ->when($abaikanId !== null, fn ($q) => $q->whereKeyNot($abaikanId))
                ->exists();

            if ($ada) {
                $fail('NIK sudah terdaftar pada santri lain.');
            }
        };
    }

    /**
     * Nilai audit kolom rahasia: hanya ditandai terisi, isinya tidak pernah dicatat.
     *
     * @param  array<string, mixed>  $nilai
     * @return array<string, mixed>
     */
    protected static function auditRahasia(array $nilai): array
    {
        foreach (self::kolomRahasiaSantri() as $key) {
            if (array_key_exists($key, $nilai)) {
                $nilai[$key] = $nilai[$key] === null ? null : 'diisi';
            }
        }

        return $nilai;
    }
}

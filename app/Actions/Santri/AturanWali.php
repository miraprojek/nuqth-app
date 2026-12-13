<?php

namespace App\Actions\Santri;

use App\Agent\Actor;
use App\Enums\HubunganWali;
use App\Models\Wali;
use App\Support\Nik;
use App\Support\Telepon;
use Closure;
use Illuminate\Validation\Rule;

/** Aturan data wali santri, dipakai BuatWali, UbahWali, ImporSantri, dan ImporWali. */
trait AturanWali
{
    /**
     * Rentang penghasilan per bulan (opsional, sensitif).
     *
     * @return array<string, string>
     */
    public static function pilihanPenghasilan(): array
    {
        return Wali::PILIHAN_PENGHASILAN;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function normalkanWali(array $input): array
    {
        if (array_key_exists('phone', $input)) {
            $input['phone'] = Telepon::untukValidasi($input['phone']);
        }

        if (array_key_exists('nik', $input)) {
            $input['nik'] = Nik::normalkan($input['nik']);
        }

        if (isset($input['email']) && is_string($input['email'])) {
            $email = mb_strtolower(trim($input['email']));
            $input['email'] = $email === '' ? null : $email;
        }

        if (isset($input['hubungan']) && is_string($input['hubungan'])) {
            $input['hubungan'] = mb_strtolower(trim($input['hubungan']));
        }

        return $input;
    }

    /** @param array<string, mixed> $input */
    protected function bolehNikWali(Actor $actor, array $input): bool
    {
        return ! array_key_exists('nik', $input) || $actor->can('santri.lihat_nik');
    }

    /** @return array<string, mixed> */
    protected function aturanWali(?int $abaikanId, bool $cekUnikDb = true): array
    {
        $nik = ['nullable', 'regex:'.Nik::POLA];

        if ($cekUnikDb) {
            $nik[] = $this->nikWaliUnik($abaikanId);
        }

        return [
            'nama' => ['required', 'string', 'max:150'],
            'hubungan' => ['required', Rule::enum(HubunganWali::class)],
            'phone' => ['nullable', 'string', 'regex:'.Telepon::POLA],
            'email' => ['nullable', 'email', 'max:150'],
            'nik' => $nik,
            'pekerjaan' => ['nullable', 'string', 'max:100'],
            'pendidikan' => ['nullable', 'string', 'max:20'],
            'penghasilan_range' => ['nullable', Rule::in(array_keys(self::pilihanPenghasilan()))],
            'alamat' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function nikWaliUnik(?int $abaikanId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($abaikanId): void {
            $ada = Wali::query()->withoutGlobalScopes()
                ->where('nik_hash', Nik::hash(is_string($value) ? $value : null))
                ->when($abaikanId !== null, fn ($q) => $q->whereKeyNot($abaikanId))
                ->exists();

            if ($ada) {
                $fail('NIK sudah terdaftar pada wali lain.');
            }
        };
    }
}

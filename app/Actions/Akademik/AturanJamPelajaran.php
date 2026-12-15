<?php

namespace App\Actions\Akademik;

use App\Enums\ProfilJam;
use App\Models\JamPelajaran;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait AturanJamPelajaran
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function normalkanJam(array $input): array
    {
        foreach (['mulai', 'selesai'] as $key) {
            if (isset($input[$key]) && is_string($input[$key]) && preg_match('/^\d{1,2}[:.]\d{2}$/', trim($input[$key]))) {
                $input[$key] = str_pad(str_replace('.', ':', trim($input[$key])), 5, '0', STR_PAD_LEFT);
            }

            if (isset($input[$key]) && is_string($input[$key]) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $input[$key])) {
                $input[$key] = substr($input[$key], 0, 5);
            }
        }

        return $input;
    }

    /** @return array<string, mixed> */
    protected function aturanJam(?int $unitId, ?string $profil, ?int $abaikanId): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'profil' => ['required', Rule::enum(ProfilJam::class)],
            'urutan' => [
                'required', 'integer', 'min:1', 'max:20',
                Rule::unique('jam_pelajaran', 'urutan')->where('unit_id', $unitId)->where('profil', $profil)
                    ->whereNull('deleted_at')->ignore($abaikanId),
            ],
            'mulai' => ['required', 'date_format:H:i'],
            'selesai' => ['required', 'date_format:H:i', 'after:mulai'],
            'is_istirahat' => ['sometimes', 'boolean'],
        ];
    }

    /** Jam dalam satu unit & profil tidak boleh beririsan. */
    protected function pastikanTidakBeririsan(int $unitId, string $profil, string $mulai, string $selesai, ?int $abaikanId): void
    {
        $bentrok = JamPelajaran::query()->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('unit_id', $unitId)
            ->where('profil', $profil)
            ->when($abaikanId !== null, fn ($q) => $q->whereKeyNot($abaikanId))
            ->where('mulai', '<', $selesai.':00')
            ->where('selesai', '>', $mulai.':00')
            ->first();

        if ($bentrok !== null) {
            throw ValidationException::withMessages([
                'mulai' => "Waktu beririsan dengan {$bentrok->label()} pada profil yang sama.",
            ]);
        }
    }
}

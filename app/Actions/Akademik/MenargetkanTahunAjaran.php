<?php

namespace App\Actions\Akademik;

use App\Agent\Actor;
use App\Models\TahunAjaran;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/**
 * Bantuan untuk Action yang menargetkan satu tahun ajaran lewat `tahun_ajaran_id`.
 */
trait MenargetkanTahunAjaran
{
    /** @param array<string, mixed> $input */
    protected function bolehAksesTahunAjaran(Actor $actor, array $input): bool
    {
        $id = $input['tahun_ajaran_id'] ?? null;

        if (! is_numeric($id)) {
            return true; // biar validasi yang menolak
        }

        $ta = TahunAjaran::withoutGlobalScope('unit')->find((int) $id);

        return $ta === null || AksesUnit::boleh($actor, $ta->unit_id);
    }

    protected function aturanTahunAjaranId(): Exists
    {
        return Rule::exists('tahun_ajaran', 'id')->whereNull('deleted_at');
    }

    /** @param array<string, mixed> $input */
    protected function tahunAjaranTerbuka(array $input): TahunAjaran
    {
        $ta = TahunAjaran::query()->findOrFail($input['tahun_ajaran_id']);

        if ($ta->isDitutup()) {
            throw ValidationException::withMessages([
                'tahun_ajaran_id' => "Tahun ajaran {$ta->nama} sudah ditutup dan tidak dapat diubah.",
            ]);
        }

        return $ta;
    }
}

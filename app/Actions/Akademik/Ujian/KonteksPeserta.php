<?php

namespace App\Actions\Akademik\Ujian;

use App\Agent\Actor;
use App\Enums\StatusPeserta;
use App\Models\UjianPeserta;
use Illuminate\Validation\ValidationException;

/** Pemeriksaan bersama Action yang dijalankan peserta CBT sendiri. */
trait KonteksPeserta
{
    /** @param array<string, mixed> $input */
    protected function bolehPeserta(Actor $actor, array $input): bool
    {
        return $actor->isSystem() || ($actor->isPesertaUjian() && (int) ($input['peserta_id'] ?? 0) === $actor->pesertaUjianId);
    }

    /**
     * Peserta milik sesi ini dan masih mengerjakan.
     *
     * @param  array<string, mixed>  $input
     */
    protected function pesertaAktif(Actor $actor, array $input, bool $izinkanJeda = false): UjianPeserta
    {
        $peserta = UjianPeserta::query()->lockForUpdate()->findOrFail((int) $input['peserta_id']);

        if (! $actor->isSystem() && ($peserta->sesi_id === null || ! hash_equals($peserta->sesi_id, (string) ($input['sesi_id'] ?? '')))) {
            throw ValidationException::withMessages(['sesi_id' => 'Sesi ujian berakhir; silakan masuk lagi.']);
        }

        if ($peserta->status === StatusPeserta::Selesai) {
            throw ValidationException::withMessages(['peserta_id' => 'Ujian sudah selesai.']);
        }

        if ($peserta->status === StatusPeserta::Dijeda && ! $izinkanJeda) {
            throw ValidationException::withMessages(['peserta_id' => 'Ujian sedang dijeda pengawas.']);
        }

        return $peserta;
    }
}

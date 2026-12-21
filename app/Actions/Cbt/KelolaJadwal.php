<?php

namespace App\Actions\Cbt;

use App\Actions\Akademik\Ujian\AksesUjian;
use App\Agent\Actor;
use App\Enums\StatusPeserta;
use App\Enums\StatusUjian;
use App\Models\Ujian;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/** Cakupan jadwal CBT mesin baru (`bank_soal_id` terisi) untuk Action pengelola jadwal. */
trait KelolaJadwal
{
    use AksesUjian;

    protected static function jadwalAda(): Exists
    {
        return Rule::exists('ujian', 'id')->whereNotNull('bank_soal_id')->whereNull('deleted_at');
    }

    /** @param  array<string, mixed>  $input */
    protected function bolehJadwal(Actor $actor, array $input): bool
    {
        return $this->bolehKelolaUjian($actor, $this->ujian($input['ujian_id'] ?? null));
    }

    protected static function jadwalTerkunci(int $id): Ujian
    {
        return Ujian::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($id);
    }

    protected static function pastikanDraf(Ujian $ujian): void
    {
        if ($ujian->status !== StatusUjian::Draft) {
            throw ValidationException::withMessages(['ujian_id' => 'Jadwal sudah aktif. Kembalikan ke draf dulu untuk mengubahnya.']);
        }
    }

    protected static function pastikanBelumDikerjakan(Ujian $ujian): void
    {
        if ($ujian->peserta()->where('status', '!=', StatusPeserta::Belum->value)->exists()) {
            throw ValidationException::withMessages(['ujian_id' => 'Sudah ada peserta yang mulai mengerjakan jadwal ini.']);
        }
    }
}

<?php

namespace App\Support\Cbt;

use App\Agent\Actor;
use App\Agent\ActorContext;
use App\Models\BankSoal;
use App\Models\User;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Akses bank soal: pemilik, pengampu mapelnya, atau staf kurikulum di unitnya. */
final class AksesBank
{
    public static function boleh(Actor $actor, ?BankSoal $bank): bool
    {
        if ($bank === null || $actor->isSystem()) {
            return true; // bank kosong ditolak validasi `exists`
        }

        return AksesUnit::boleh($actor, $bank->unit_id)
            && (AksesNilai::kurikulum($actor) || self::milik($actor, $bank->pegawai_id) || self::mengampu($actor, $bank->mapel_id));
    }

    public static function mengampu(Actor $actor, int $mapelId): bool
    {
        $pegawaiId = self::pegawaiId($actor);

        return $pegawaiId !== null && DB::table('mapel_kelas')->where('mapel_id', $mapelId)->where('pegawai_id', $pegawaiId)->exists();
    }

    /** @param  Builder<covariant BankSoal>  $query */
    public static function saringSaatIni(Builder $query): void
    {
        $user = auth()->user();
        $actor = ActorContext::current() ?? ($user instanceof User ? Actor::fromUser($user) : null);

        if ($actor === null || AksesNilai::kurikulum($actor)) {
            return;
        }

        $pegawaiId = self::pegawaiId($actor) ?? 0;
        $query->where(fn (Builder $q) => $q->where('bank_soal.pegawai_id', $pegawaiId)
            ->orWhereIn('bank_soal.mapel_id', DB::table('mapel_kelas')->select('mapel_id')->where('pegawai_id', $pegawaiId)));
    }

    private static function milik(Actor $actor, ?int $pegawaiId): bool
    {
        return $pegawaiId !== null && $pegawaiId === self::pegawaiId($actor);
    }

    private static function pegawaiId(Actor $actor): ?int
    {
        return $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);
    }
}

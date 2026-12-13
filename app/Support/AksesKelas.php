<?php

namespace App\Support;

use App\Agent\Actor;
use App\Agent\ActorContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cakupan kelas (SPEC §5.2 `kelas:{id}`, §4.2): ustadz hanya melihat santri di kelas yang ia ampu
 * dan wali kelas di kelas perwaliannya. Berlaku bila Actor punya `santri.view_kelas` tetapi
 * tidak punya `santri.view` (lihat semua santri di unitnya).
 */
final class AksesKelas
{
    public const IZIN_UNIT = 'santri.view';

    public const IZIN_KELAS = 'santri.view_kelas';

    /**
     * null = tidak dibatasi kelas; array = id kelas yang boleh dilihat.
     *
     * @return list<int>|null
     */
    public static function ids(Actor $actor): ?array
    {
        if ($actor->isSystem() || $actor->can(self::IZIN_UNIT) || ! $actor->can(self::IZIN_KELAS)) {
            return null;
        }

        return $actor->userId === null ? [] : self::kelasMilik($actor->userId);
    }

    /** @return list<int>|null */
    public static function idsTerbatasSaatIni(): ?array
    {
        $actor = ActorContext::current();

        if ($actor === null) {
            $user = auth()->user();

            if (! $user instanceof User) {
                return null;
            }

            $actor = Actor::fromUser($user);
        }

        return self::ids($actor);
    }

    /**
     * Kelas yang diampu (mapel) atau diwalikan oleh pegawai milik user ini.
     *
     * @return list<int>
     */
    public static function kelasMilik(int $userId): array
    {
        $pegawaiId = DB::table('pegawai')->where('user_id', $userId)->whereNull('deleted_at')->value('id');

        if ($pegawaiId === null) {
            return [];
        }

        $wali = DB::table('kelas')->where('wali_kelas_id', $pegawaiId)->whereNull('deleted_at')->pluck('id');
        $ampu = DB::table('mapel_kelas')->where('pegawai_id', $pegawaiId)->pluck('kelas_id');

        return $wali->merge($ampu)->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
    }
}

<?php

namespace App\Support\Cbt;

use App\Actions\Akademik\Ujian\AksesUjian;
use App\Agent\Actor;
use App\Models\Ujian;

/** Siapa yang boleh membaca hasil CBT: pembuat jadwal, pengampu mapelnya, dan kurikulum. Pengawas ruang tidak. */
final class AksesHasil
{
    use AksesUjian;

    public static function boleh(Actor $actor, Ujian $ujian): bool
    {
        return ($actor->isSystem() || $actor->can('ujian.view')) && (new self)->bolehKelolaUjian($actor, $ujian);
    }
}

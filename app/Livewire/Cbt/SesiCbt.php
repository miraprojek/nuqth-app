<?php

namespace App\Livewire\Cbt;

use App\Agent\Actor;
use App\Agent\Channel;

/** Kunci sesi CBT di session browser (D-060). Satu browser = satu `sesi_id` acak. */
final class SesiCbt
{
    public const PESERTA = 'cbt.peserta_id';

    public const SESI = 'cbt.sesi_id';

    public static function sesiId(): string
    {
        $id = session(self::SESI);

        if (! is_string($id) || $id === '') {
            $id = bin2hex(random_bytes(20));
            session([self::SESI => $id]);
        }

        return $id;
    }

    public static function pesertaId(): ?int
    {
        $id = session(self::PESERTA);

        return is_numeric($id) ? (int) $id : null;
    }

    public static function tamu(): Actor
    {
        return new Actor(userId: null, channel: Channel::Web, ip: request()->ip(), userAgent: request()->userAgent());
    }

    public static function peserta(int $pesertaId): Actor
    {
        return Actor::pesertaUjian($pesertaId, request()->ip(), request()->userAgent());
    }

    public static function keluar(): void
    {
        session()->forget(self::PESERTA);
    }
}

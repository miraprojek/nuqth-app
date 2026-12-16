<?php

namespace App\Filament\Support;

use App\Agent\Actor;
use App\Checkers\PenandaKerja;
use App\Enums\Lampu;
use App\Models\User;

/**
 * Badge sidebar dari mesin penanda kerja (SPEC §8.3): angka sama dengan daftar "Yang Perlu Anda Kerjakan",
 * dibaca dari cache 5 menit per pengguna, dan disembunyikan bila 0. Warna mengikuti tingkat checker; judulnya
 * menjadi tooltip sehingga arti badge tidak hanya bergantung pada warna.
 */
trait PenandaMenu
{
    /** @return list<string> kunci checker yang dijumlahkan */
    abstract protected static function kunciPenanda(): array;

    public static function getNavigationBadge(): ?string
    {
        $n = self::jumlahPenanda();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        $penanda = app(PenandaKerja::class);

        foreach (static::kunciPenanda() as $key) {
            if ($penanda->checker($key)?->severity() === Lampu::Merah) {
                return 'danger';
            }
        }

        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        $penanda = app(PenandaKerja::class);

        return collect(static::kunciPenanda())->map(fn (string $k): ?string => $penanda->checker($k)?->title())->filter()->implode(' · ') ?: null;
    }

    private static function jumlahPenanda(): int
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return 0;
        }

        $actor = Actor::fromUser($user);
        $penanda = app(PenandaKerja::class);

        return array_sum(array_map(fn (string $k): int => $penanda->jumlah($actor, $k), static::kunciPenanda()));
    }
}

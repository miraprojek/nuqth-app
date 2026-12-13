<?php

namespace App\Agent;

/**
 * Tingkat risiko sebuah Action (SPEC §13.5).
 *
 * R0 baca · R1 tulis ringan & bisa dibatalkan · R2 berdampak ke orang/uang · R3 terlarang untuk agent.
 */
enum Risk: string
{
    case R0 = 'R0';
    case R1 = 'R1';
    case R2 = 'R2';
    case R3 = 'R3';

    public function level(): int
    {
        return match ($this) {
            self::R0 => 0,
            self::R1 => 1,
            self::R2 => 2,
            self::R3 => 3,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::R0 => 'R0 — Baca',
            self::R1 => 'R1 — Tulis ringan',
            self::R2 => 'R2 — Berdampak ke orang/uang',
            self::R3 => 'R3 — Terlarang untuk agent',
        };
    }

    /** Apakah Action dengan risiko ini mengubah data (dan wajib diaudit). */
    public function writes(): bool
    {
        return $this !== self::R0;
    }

    public function isAtMost(self $other): bool
    {
        return $this->level() <= $other->level();
    }
}

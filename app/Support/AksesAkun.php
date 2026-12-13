<?php

namespace App\Support;

use App\Agent\Actor;
use App\Models\User;

/**
 * Aturan siapa boleh mengelola akun siapa (SPEC §5, docs/DECISIONS.md D-019).
 *
 * - Akun Super Admin hanya dikelola Super Admin.
 * - Akun berperan istimewa hanya dikelola pemegang `peran.assign`.
 * - Actor berunit hanya mengelola akun yang berbagi minimal satu unit dengannya.
 */
final class AksesAkun
{
    public static function bolehKelola(Actor $actor, User $target): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        $roles = $target->getRoleNames()->all();

        if (in_array(Peran::SUPER_ADMIN, $roles, true) && ! $actor->can(Actor::ALL_PERMISSIONS)) {
            return false;
        }

        foreach ($roles as $role) {
            if (Peran::istimewa((string) $role) && ! $actor->can('peran.assign')) {
                return false;
            }
        }

        $ids = AksesUnit::ids($actor);

        if ($ids === null) {
            return true;
        }

        return array_intersect($ids, AksesUnit::idsMilik($target->id)) !== [];
    }

    /**
     * Apakah Actor boleh memberikan/mencabut peran ini.
     */
    public static function bolehBeriPeran(Actor $actor, string $role): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        if ($role === Peran::SUPER_ADMIN) {
            return $actor->can(Actor::ALL_PERMISSIONS);
        }

        return ! Peran::istimewa($role) || $actor->can('peran.assign');
    }
}

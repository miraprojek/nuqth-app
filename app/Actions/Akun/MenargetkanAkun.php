<?php

namespace App\Actions\Akun;

use App\Agent\Actor;
use App\Models\User;
use App\Support\AksesAkun;
use App\Support\AksesUnit;
use App\Support\Peran;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/**
 * Bantuan bersama Action akun: target, hak kelola, batas Super Admin, cakupan unit.
 */
trait MenargetkanAkun
{
    /** @param array<string, mixed> $input */
    protected function targetAkun(array $input): ?User
    {
        $id = $input['user_id'] ?? null;

        return is_numeric($id) ? User::query()->find((int) $id) : null;
    }

    /**
     * Target ada, boleh dikelola Actor, dan (opsional) bukan akun Actor sendiri.
     *
     * @param  array<string, mixed>  $input
     */
    protected function bolehKelolaTarget(Actor $actor, array $input, bool $bukanDiriSendiri = true): bool
    {
        $target = $this->targetAkun($input);

        if ($target === null) {
            return true; // biar validasi `exists` yang menolak
        }

        if ($bukanDiriSendiri && $actor->userId === $target->id) {
            return false;
        }

        return AksesAkun::bolehKelola($actor, $target);
    }

    protected function aturanUserId(): Exists
    {
        return Rule::exists('users', 'id')->whereNull('deleted_at');
    }

    protected function jumlahSuperAdminAktif(?int $kecualiUserId = null): int
    {
        return User::role(Peran::SUPER_ADMIN)
            ->where('status', User::STATUS_AKTIF)
            ->when($kecualiUserId !== null, fn ($q) => $q->whereKeyNot($kecualiUserId))
            ->count();
    }

    /** Super Admin aktif maksimal N akun (SPEC §5.1). */
    protected function pastikanKuotaSuperAdmin(?int $kecualiUserId = null): void
    {
        $maks = (int) config('nuqth_izin.maks_super_admin', 2);

        if ($this->jumlahSuperAdminAktif($kecualiUserId) >= $maks) {
            throw ValidationException::withMessages([
                'roles' => "Super Admin aktif maksimal {$maks} akun.",
            ]);
        }
    }

    /** Super Admin aktif terakhir tidak boleh dicabut/dinonaktifkan. */
    protected function pastikanBukanSuperAdminTerakhir(User $target, string $field): void
    {
        if ($target->isSuperAdmin() && $target->isActive() && $this->jumlahSuperAdminAktif($target->id) === 0) {
            throw ValidationException::withMessages([
                $field => 'Ini Super Admin aktif terakhir. Tambahkan Super Admin lain lebih dulu.',
            ]);
        }
    }

    /**
     * Semua unit yang diminta harus dalam cakupan Actor; Actor berunit wajib memberi minimal satu unit.
     *
     * @param  list<int>  $unitIds
     */
    protected function bolehBeriUnit(Actor $actor, array $unitIds, bool $wajibAda): bool
    {
        $ids = AksesUnit::ids($actor);

        if ($ids === null) {
            return true;
        }

        if ($wajibAda && $unitIds === []) {
            return false;
        }

        return array_diff($unitIds, $ids) === [];
    }

    /**
     * Unit baru: pilihan Actor dalam cakupannya + unit lama di luar cakupan Actor (tidak tersentuh).
     *
     * @param  list<int>  $diminta
     * @param  list<int>  $lama
     * @return list<int>
     */
    protected function gabungUnit(Actor $actor, array $diminta, array $lama): array
    {
        $ids = AksesUnit::ids($actor);

        if ($ids === null) {
            $hasil = $diminta;
        } else {
            $hasil = [...array_intersect($diminta, $ids), ...array_diff($lama, $ids)];
        }

        $hasil = array_values(array_unique(array_map('intval', $hasil)));
        sort($hasil);

        return $hasil;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<int>
     */
    protected static function idsDariInput(array $input, string $key): array
    {
        $nilai = $input[$key] ?? [];

        if (! is_array($nilai)) {
            return [];
        }

        return array_values(array_map('intval', array_filter($nilai, 'is_numeric')));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    protected static function peranDariInput(array $input): array
    {
        $nilai = $input['roles'] ?? [];

        return is_array($nilai) ? array_values(array_map('strval', array_filter($nilai, 'is_string'))) : [];
    }
}

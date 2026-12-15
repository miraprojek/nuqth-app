<?php

namespace App\Support\Notifikasi;

use App\Models\Alumni;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Support\Peran;
use App\Support\Telepon;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/** Satu penerima notifikasi; kanal yang tidak punya alamat (tanpa HP/akun/email) dilewati. */
final readonly class Penerima
{
    public function __construct(
        public ?string $nama,
        public ?string $phone = null,
        public ?string $email = null,
        public ?int $userId = null,
    ) {}

    public static function user(User $user): self
    {
        return new self($user->name, Telepon::normalisasi($user->phone), $user->email, $user->id);
    }

    public static function nomor(string $phone, ?string $nama = null): self
    {
        return new self($nama, Telepon::normalisasi($phone));
    }

    /**
     * Wali santri yang `boleh_terima_notif` (SPEC §7.2).
     *
     * @return list<self>
     */
    public static function waliSantri(Santri|int $santri): array
    {
        $santri = $santri instanceof Santri ? $santri : Santri::query()->withoutGlobalScopes()->find($santri);

        if ($santri === null) {
            return [];
        }

        return $santri->wali()->wherePivot('boleh_terima_notif', true)->get()
            ->map(fn (Wali $w): self => new self($w->nama, Telepon::normalisasi($w->phone), $w->email, $w->user_id))
            ->values()->all();
    }

    public static function alumni(Alumni $alumni): self
    {
        return new self($alumni->nama, Telepon::normalisasi($alumni->phone), $alumni->email, $alumni->user_id);
    }

    /**
     * Pengguna aktif pemegang izin (lewat peran), opsional dibatasi unit. Tanpa pemegang → Super Admin.
     *
     * @return list<self>
     */
    public static function pemegangIzin(string $izin, ?int $unitId = null): array
    {
        try {
            $query = User::permission($izin)->where('status', User::STATUS_AKTIF);
        } catch (PermissionDoesNotExist) {
            return [];
        }

        if ($unitId !== null) {
            $query->where(fn (Builder $q) => $q->whereHas('units', fn (Builder $u) => $u->whereKey($unitId))->orWhereDoesntHave('units'));
        }

        $users = $query->get();

        if ($users->isEmpty()) {
            $users = User::role(Peran::SUPER_ADMIN)->where('status', User::STATUS_AKTIF)->get();
        }

        return $users->map(fn (User $u): self => self::user($u))->values()->all();
    }
}

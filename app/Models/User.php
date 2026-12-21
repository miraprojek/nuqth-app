<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Support\Peran;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Concerns\InteractsWithPasskeys;
use Spatie\Permission\Traits\HasRoles;

/**
 * Akun pengguna (SPEC §7.2). Perubahan data akun dari UI/API/MCP lewat Action App\Actions\Akun\*.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $google_id
 * @property string|null $google_email
 * @property string $status
 * @property bool $wajib_ganti_sandi
 * @property Carbon|null $last_login_at
 * @property string $locale
 * @property-read Collection<int, Unit> $units
 * @property-read Pegawai|null $pegawai
 */
#[Fillable(['name', 'email', 'phone', 'password', 'status', 'wajib_ganti_sandi', 'locale'])]
#[Hidden(['password', 'remember_token', 'google_id'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasPasskeys
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPembuat, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, InteractsWithPasskeys, Notifiable, SoftDeletes;

    public const STATUS_AKTIF = 'aktif';

    public const STATUS_NONAKTIF = 'nonaktif';

    protected string $guard_name = 'web';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'wajib_ganti_sandi' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Unit, $this> */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class)->withTimestamps();
    }

    /** @return HasOne<Pegawai, $this> */
    public function pegawai(): HasOne
    {
        return $this->hasOne(Pegawai::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_AKTIF;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Peran::SUPER_ADMIN);
    }

    public function hasAppAuthentication(): bool
    {
        return filled($this->app_authentication_secret);
    }

    /** Peran user ini mewajibkan verifikasi dua langkah (SPEC §14). */
    public function wajib2fa(): bool
    {
        return $this->hasAnyRole(Peran::wajib2fa());
    }

    /**
     * Panel admin hanya untuk akun aktif berperan staf (D-015).
     * Santri, wali santri, dan alumni memakai portal (Fase 10).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return $this->getRoleNames()->contains(fn (string $role): bool => Peran::bolehPanel($role));
    }
}

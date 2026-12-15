<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Ruang (D-027; diperluas Sarpras Fase 8). Unit null = dipakai bersama. `kode_lapor` = isi QR publik /lapor/{kode}
 * (acak, terpisah dari kode internal agar QR tidak menebak ruang lain).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $kode
 * @property string|null $kode_lapor
 * @property string $nama
 * @property string|null $jenis
 * @property string|null $gedung
 * @property string|null $lantai
 * @property int|null $kapasitas
 * @property int|null $pj_user_id
 * @property-read Unit|null $unit
 * @property-read User|null $pj
 */
class Ruang extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'ruang';

    public const KOLOM = ['unit_id', 'kode', 'nama', 'kapasitas', 'jenis', 'gedung', 'lantai', 'pj_user_id'];

    public const JENIS = ['kelas' => 'Kelas', 'asrama' => 'Asrama', 'kantor' => 'Kantor', 'masjid' => 'Masjid/Musala', 'lab' => 'Laboratorium',
        'perpustakaan' => 'Perpustakaan', 'umum' => 'Fasilitas umum', 'lainnya' => 'Lainnya'];

    protected $fillable = self::KOLOM;

    protected static function booted(): void
    {
        static::creating(function (Ruang $ruang): void {
            $ruang->kode_lapor ??= self::kodeLaporBaru();
        });
    }

    public static function kodeLaporBaru(): string
    {
        do {
            $kode = strtolower(Str::random(10));
        } while (self::query()->withoutGlobalScopes()->withTrashed()->where('kode_lapor', $kode)->exists());

        return $kode;
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pj(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pj_user_id');
    }

    /** @return HasMany<Inventaris, $this> */
    public function inventaris(): HasMany
    {
        return $this->hasMany(Inventaris::class);
    }
}

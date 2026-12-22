<?php

namespace App\Models;

use App\Enums\Jenjang;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Unit pendidikan (SPEC §6.1, §7.1), mis. TMI/KMI, SMP, SMK.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property Jenjang $jenjang
 * @property string|null $npsn
 * @property int|null $kepala_user_id
 * @property string|null $kurikulum
 * @property string|null $alamat
 * @property array<string, string|null>|null $identitas
 * @property-read User|null $kepala
 * @property-read TahunAjaran|null $tahunAjaranAktif
 */
class Unit extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $fillable = ['kode', 'nama', 'jenjang', 'npsn', 'kepala_user_id', 'kurikulum', 'alamat', 'identitas'];

    /** Kolom yang dapat diubah lewat Action (urutan = urutan audit). */
    public const KOLOM = ['kode', 'nama', 'jenjang', 'npsn', 'kepala_user_id', 'kurikulum', 'alamat'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenjang' => Jenjang::class,
            'identitas' => 'array',
        ];
    }

    public static function kolomUnit(): string
    {
        return 'id';
    }

    /** @return BelongsTo<User, $this> */
    public function kepala(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kepala_user_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /** @return HasMany<TahunAjaran, $this> */
    public function tahunAjaran(): HasMany
    {
        return $this->hasMany(TahunAjaran::class);
    }

    /** @return HasOne<TahunAjaran, $this> */
    public function tahunAjaranAktif(): HasOne
    {
        return $this->hasOne(TahunAjaran::class)->where('is_aktif', true);
    }
}

<?php

namespace App\Models;

use App\Enums\JenisProfilBel;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Profil bel (reguler/Ramadhan/ujian); satu profil aktif per unit.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $nama
 * @property JenisProfilBel $jenis
 * @property bool $aktif
 * @property Carbon|null $berlaku_mulai
 * @property Carbon|null $berlaku_selesai
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BelProfil extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'bel_profil';

    protected $fillable = ['unit_id', 'nama', 'jenis', 'aktif', 'berlaku_mulai', 'berlaku_selesai'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jenis' => JenisProfilBel::class, 'aktif' => 'boolean', 'berlaku_mulai' => 'date', 'berlaku_selesai' => 'date'];
    }

    /** @return HasMany<BelJadwal, $this> */
    public function jadwal(): HasMany
    {
        return $this->hasMany(BelJadwal::class, 'bel_profil_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}

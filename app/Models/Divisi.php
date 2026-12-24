<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Divisi pengurus pondok (unit kosong) atau unit (Tahap 12G-1, D-219).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $nama
 * @property int $urutan
 */
class Divisi extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'divisi';

    protected $fillable = ['unit_id', 'nama', 'urutan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['urutan' => 'integer'];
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

    /** @return HasMany<StrukturOrganisasi, $this> */
    public function jabatan(): HasMany
    {
        return $this->hasMany(StrukturOrganisasi::class);
    }
}

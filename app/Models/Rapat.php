<?php

namespace App\Models;

use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Rapat: undangan, kehadiran, notulen, tindak lanjut.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $judul
 * @property string|null $agenda
 * @property Carbon $mulai
 * @property Carbon|null $selesai
 * @property string|null $tempat
 * @property int|null $pimpinan_id
 * @property StatusLayanan $status
 * @property string|null $notulen
 * @property int|null $notulis_id
 * @property Carbon|null $undangan_dikirim_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Rapat extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'rapat';

    protected $fillable = ['unit_id', 'judul', 'agenda', 'mulai', 'selesai', 'tempat', 'pimpinan_id', 'status', 'notulen', 'notulis_id', 'undangan_dikirim_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mulai' => 'datetime', 'selesai' => 'datetime', 'status' => StatusLayanan::class, 'undangan_dikirim_pada' => 'datetime'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return HasMany<RapatPeserta, $this> */
    public function peserta(): HasMany
    {
        return $this->hasMany(RapatPeserta::class, 'rapat_id');
    }

    /** @return HasMany<RapatTindakLanjut, $this> */
    public function tindakLanjut(): HasMany
    {
        return $this->hasMany(RapatTindakLanjut::class, 'rapat_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pimpinan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pimpinan_id');
    }
}

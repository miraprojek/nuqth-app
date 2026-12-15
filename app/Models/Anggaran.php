<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Anggaran tahunan: RAPBS pondok atau RKAS Dana BOS per unit.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int $tahun
 * @property string $jenis
 * @property string $nama
 * @property int $pagu_pendapatan
 * @property StatusDokumen $status
 * @property int|null $disahkan_oleh
 * @property Carbon|null $disahkan_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Anggaran extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'anggaran';

    protected $fillable = ['unit_id', 'tahun', 'jenis', 'nama', 'pagu_pendapatan', 'status', 'disahkan_oleh', 'disahkan_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pagu_pendapatan' => 'integer', 'status' => StatusDokumen::class, 'disahkan_pada' => 'datetime'];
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

    /** @return HasMany<AnggaranBaris, $this> */
    public function baris(): HasMany
    {
        return $this->hasMany(AnggaranBaris::class, 'anggaran_id');
    }
}

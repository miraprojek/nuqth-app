<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Slip gaji seorang pegawai dalam satu periode (rincian di gaji_slip_item).
 *
 * @property int $id
 * @property string $nomor
 * @property int $gaji_periode_id
 * @property int $pegawai_id
 * @property int $jam_mengajar
 * @property int $hari_hadir
 * @property int $tarif_per_jam
 * @property int $bruto
 * @property int $potongan
 * @property int $neto
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GajiSlip extends Model
{
    use HasPembuat;

    protected $table = 'gaji_slip';

    protected $fillable = ['nomor', 'gaji_periode_id', 'pegawai_id', 'jam_mengajar', 'hari_hadir', 'tarif_per_jam', 'bruto', 'potongan', 'neto'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['bruto' => 'integer', 'potongan' => 'integer', 'neto' => 'integer', 'tarif_per_jam' => 'integer'];
    }

    /** @return BelongsTo<GajiPeriode, $this> */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(GajiPeriode::class, 'gaji_periode_id');
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withTrashed();
    }

    /** @return HasMany<GajiSlipItem, $this> */
    public function item(): HasMany
    {
        return $this->hasMany(GajiSlipItem::class, 'gaji_slip_id');
    }
}

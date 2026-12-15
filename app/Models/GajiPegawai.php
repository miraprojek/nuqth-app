<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Komponen gaji yang berlaku untuk seorang pegawai beserta nominalnya (persen: basis poin, 500 = 5%).
 *
 * @property int $id
 * @property int $pegawai_id
 * @property int $gaji_komponen_id
 * @property int $nominal
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GajiPegawai extends Model
{
    use HasPembuat;

    protected $table = 'gaji_pegawai';

    protected $fillable = ['pegawai_id', 'gaji_komponen_id', 'nominal'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['nominal' => 'integer'];
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withTrashed();
    }

    /** @return BelongsTo<GajiKomponen, $this> */
    public function komponen(): BelongsTo
    {
        return $this->belongsTo(GajiKomponen::class, 'gaji_komponen_id');
    }
}

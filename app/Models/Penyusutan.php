<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Penyusutan bulanan satu aset tetap (satu baris per aset per bulan).
 *
 * @property int $id
 * @property int $aset_tetap_id
 * @property int $tahun
 * @property int $bulan
 * @property int $jumlah
 * @property int $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Penyusutan extends Model
{
    use HasPembuat;

    protected $table = 'penyusutan';

    protected $fillable = ['aset_tetap_id', 'tahun', 'bulan', 'jumlah', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jumlah' => 'integer'];
    }

    /** @return BelongsTo<AsetTetap, $this> */
    public function aset(): BelongsTo
    {
        return $this->belongsTo(AsetTetap::class, 'aset_tetap_id');
    }

    /** @return BelongsTo<Jurnal, $this> */
    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class);
    }
}

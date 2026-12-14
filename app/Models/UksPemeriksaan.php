<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Pemeriksaan kesehatan berkala: TB/BB/IMT, gigi, mata (SPEC §6.7).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property Carbon $tanggal
 * @property string|null $tinggi_cm
 * @property string|null $berat_kg
 * @property string|null $imt
 * @property string|null $kategori_imt
 * @property string|null $gigi
 * @property string|null $mata
 * @property string|null $visus
 * @property string|null $catatan
 * @property-read Santri $santri
 */
class UksPemeriksaan extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'uks_pemeriksaan';

    protected $fillable = ['unit_id', 'santri_id', 'tanggal', 'tinggi_cm', 'berat_kg', 'imt', 'kategori_imt', 'gigi', 'mata', 'visus', 'catatan', 'petugas_id'];

    protected $hidden = ['catatan'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'catatan' => 'encrypted', 'tinggi_cm' => 'decimal:1', 'berat_kg' => 'decimal:1', 'imt' => 'decimal:1'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}

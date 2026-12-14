<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ringkasan capaian hafalan per santri (dihitung ulang oleh Action setoran; D-064).
 *
 * @property int $id
 * @property int $santri_id
 * @property int $ayat_hafal
 * @property int $juz_penuh
 * @property list<int> $per_juz
 * @property Carbon|null $setoran_terakhir
 * @property-read Santri $santri
 */
class TahfidzCapaian extends Model
{
    protected $table = 'tahfidz_capaian';

    protected $fillable = ['santri_id', 'ayat_hafal', 'juz_penuh', 'per_juz', 'setoran_terakhir'];

    protected function casts(): array
    {
        return ['per_juz' => 'array', 'setoran_terakhir' => 'date'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** Persen hafal dari 6.236 ayat (1 desimal). */
    public function persenTotal(): float
    {
        return round($this->ayat_hafal * 100 / 6236, 1);
    }
}

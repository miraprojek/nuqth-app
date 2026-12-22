<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nilai satu aspek dari satu penguji (Tahap 12C-2).
 *
 * @property int $id
 * @property int $ujian_lisan_giliran_id
 * @property int $ujian_lisan_penguji_id
 * @property string $aspek_kode
 * @property string $nilai
 * @property-read UjianLisanGiliran $giliran
 * @property-read UjianLisanPenguji $penguji
 */
class UjianLisanNilai extends Model
{
    use HasPembuat;

    protected $table = 'ujian_lisan_nilai';

    protected $fillable = ['ujian_lisan_giliran_id', 'ujian_lisan_penguji_id', 'aspek_kode', 'nilai'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nilai' => 'decimal:1',
        ];
    }

    /** @return BelongsTo<UjianLisanGiliran, $this> */
    public function giliran(): BelongsTo
    {
        return $this->belongsTo(UjianLisanGiliran::class, 'ujian_lisan_giliran_id');
    }

    /** @return BelongsTo<UjianLisanPenguji, $this> */
    public function penguji(): BelongsTo
    {
        return $this->belongsTo(UjianLisanPenguji::class, 'ujian_lisan_penguji_id');
    }
}

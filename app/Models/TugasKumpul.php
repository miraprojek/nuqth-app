<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pengumpulan tugas santri + nilai & umpan balik ustadz.
 *
 * @property int $id
 * @property int $tugas_id
 * @property int $santri_id
 * @property string|null $teks
 * @property string|null $berkas
 * @property Carbon $dikumpulkan_pada
 * @property bool $terlambat
 * @property string|null $nilai
 * @property string|null $umpan_balik
 * @property int|null $dinilai_oleh
 * @property Carbon|null $dinilai_pada
 * @property-read Tugas $tugas
 * @property-read Santri $santri
 */
class TugasKumpul extends Model
{
    use HasPembuat;

    protected $table = 'tugas_kumpul';

    protected $fillable = ['tugas_id', 'santri_id', 'teks', 'berkas', 'dikumpulkan_pada', 'terlambat', 'nilai', 'umpan_balik', 'dinilai_oleh', 'dinilai_pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dikumpulkan_pada' => 'datetime',
            'terlambat' => 'boolean',
            'nilai' => 'decimal:2',
            'dinilai_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tugas, $this> */
    public function tugas(): BelongsTo
    {
        return $this->belongsTo(Tugas::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes()->withTrashed();
    }
}

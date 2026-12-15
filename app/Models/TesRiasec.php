<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Hasil tes minat RIASEC (SPEC §6.7 Bimbingan Karier). Rekomendasi = bahan diskusi, bukan keputusan.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property Carbon $tanggal
 * @property array<string, int> $jawaban
 * @property array<string, int> $skor
 * @property string $kode
 * @property array<string, mixed> $rekomendasi
 * @property string|null $catatan_konselor
 * @property-read Santri $santri
 */
class TesRiasec extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'tes_riasec';

    protected $fillable = ['unit_id', 'santri_id', 'tanggal', 'jawaban', 'skor', 'kode', 'rekomendasi', 'catatan_konselor'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jawaban' => 'array', 'skor' => 'array', 'rekomendasi' => 'array'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}

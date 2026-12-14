<?php

namespace App\Models;

use App\Enums\Kebiasaan;
use App\Enums\SumberKebiasaan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jurnal 7 Kebiasaan Anak Indonesia Hebat (SPEC §6.7 Kesiswaan): satu baris per santri per hari.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property Carbon $tanggal
 * @property bool $bangun_pagi
 * @property bool $beribadah
 * @property bool $berolahraga
 * @property bool $makan_sehat
 * @property bool $gemar_belajar
 * @property bool $bermasyarakat
 * @property bool $tidur_cepat
 * @property int $skor
 * @property SumberKebiasaan $sumber
 * @property string|null $catatan
 * @property-read Santri $santri
 */
class KebiasaanHarian extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'kebiasaan_harian';

    protected $fillable = ['unit_id', 'santri_id', 'tanggal', 'bangun_pagi', 'beribadah', 'berolahraga', 'makan_sehat', 'gemar_belajar', 'bermasyarakat', 'tidur_cepat', 'skor', 'sumber', 'catatan'];

    protected function casts(): array
    {
        $casts = ['tanggal' => 'date', 'skor' => 'integer', 'sumber' => SumberKebiasaan::class];
        foreach (Kebiasaan::kolom() as $kolom) {
            $casts[$kolom] = 'boolean';
        }

        return $casts;
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}

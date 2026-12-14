<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Riwayat imunisasi santri (SPEC §6.7).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property string $jenis
 * @property int $dosis
 * @property Carbon $tanggal
 * @property string|null $pelaksana
 * @property string|null $catatan
 * @property-read Santri $santri
 */
class Imunisasi extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'imunisasi';

    protected $fillable = ['unit_id', 'santri_id', 'jenis', 'dosis', 'tanggal', 'pelaksana', 'catatan', 'petugas_id'];

    public const JENIS = ['BIAS DT', 'BIAS Td', 'MR (Campak-Rubela)', 'HPV', 'Hepatitis B', 'Tetanus', 'Meningitis', 'Influenza', 'COVID-19', 'Lainnya'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'dosis' => 'integer'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}

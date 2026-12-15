<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal bel per hari (1=Senin … 7=Ahad).
 *
 * @property int $id
 * @property int $bel_profil_id
 * @property int $hari
 * @property string $jam
 * @property string $label
 * @property int|null $bel_suara_id
 * @property string|null $teks_tts
 * @property bool $aktif
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BelJadwal extends Model
{
    use HasPembuat;

    protected $table = 'bel_jadwal';

    protected $fillable = ['bel_profil_id', 'hari', 'jam', 'label', 'bel_suara_id', 'teks_tts', 'aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hari' => 'integer', 'aktif' => 'boolean'];
    }

    /** @return BelongsTo<BelProfil, $this> */
    public function profil(): BelongsTo
    {
        return $this->belongsTo(BelProfil::class, 'bel_profil_id');
    }

    /** @return BelongsTo<BelSuara, $this> */
    public function suara(): BelongsTo
    {
        return $this->belongsTo(BelSuara::class, 'bel_suara_id');
    }
}
